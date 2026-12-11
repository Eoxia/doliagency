<?php

/* Copyright (C) 2026 Eoxia <dev@eoxia.com>
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * \file    class/doliagencymailer.class.php
 * \ingroup doliagency
 * \brief   Sending of the mails of the module: by a mailbox of Inbox, by the mass mailing server or by the mail setup of Dolibarr
 */

/**
 * Sends a mail written in DoliAgency from a mailbox of Inbox the user may send from: its own mail server sends it and a
 * copy goes to its Sent folder, as for a mail written in Inbox. Without Inbox, or without a mailbox for the user, the
 * mail setup of Dolibarr sends it.
 *
 * The server of a mailbox is not made for hundreds of mails in a row: it refuses them past its quota. When the EMailing
 * module has a server of its own (Home > Setup > Emails > EMailing: SendGrid or any other), the same senders may send by it
 *
 * The classes of Inbox change from a version to another: each one is checked before it is called
 */
class DoliAgencyMailer
{
    /**
     * @var string Sender key of the mail setup of Dolibarr
     */
    public const DOLIBARR = 'dolibarr';

    /**
     * @var string Sender key of the server of the EMailing module, also the prefix of the mailboxes of Inbox sent by it
     */
    public const EMAILING = 'emailing';

    /**
     * @var DoliDB Database handler
     */
    public DoliDB $db;

    /**
     * @var string Error of the last sending
     */
    public string $error = '';

    /**
     * @var string Message-ID of the last mail sent, without the angle brackets
     */
    public string $messageId = '';

    /**
     * Constructor
     *
     * @param DoliDB $db Database handler
     */
    public function __construct(DoliDB $db)
    {
        $this->db = $db;
    }

    /**
     * Inbox is there, in a version that can send a mail written elsewhere, and the user may use it
     *
     * @param  User $user User
     * @return bool
     */
    public static function inboxAvailable(User $user): bool
    {
        if (!isModEnabled('inbox') || !$user->hasRight('inbox', 'webmail', 'use')) {
            return false;
        }
        foreach (['/inbox/class/inboxaccount.class.php', '/inbox/class/inboxaccess.class.php', '/inbox/class/inboxmailbuilder.class.php', '/inbox/class/connector/inboxconnectorfactory.class.php'] as $file) {
            if (!dol_include_once($file)) {
                return false;
            }
        }
        dol_include_once('/inbox/class/inboxcomposer.class.php');
        if (
            !class_exists('InboxAccess') || !method_exists('InboxAccess', 'getAccounts') || !class_exists('InboxMailBuilder') || !method_exists('InboxMailBuilder', 'build')
            || !class_exists('InboxConnectorFactory') || !method_exists('InboxConnectorFactory', 'forAccount')
        ) {
            dol_syslog(__METHOD__ . ' classes of Inbox to send missing in its installed version', LOG_WARNING);
            return false;
        }
        foreach (['from', 'to', 'subject', 'html'] as $property) {
            if (!property_exists('InboxMailBuilder', $property)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The EMailing module has its own sending server (SendGrid or any other), apart from the one of the everyday mails
     *
     * @return bool
     */
    public static function emailingAvailable(): bool
    {
        return !in_array(getDolGlobalString('MAIN_MAIL_SENDMODE_EMAILING'), ['', 'default'], true);
    }

    /**
     * Senders the user may choose: the mailboxes of Inbox he may send from (in his order), else the mail setup of
     * Dolibarr, then the same addresses sent by the server of the EMailing module when it has one
     *
     * @param  User $user User
     * @return array<string, array{email: string, name: string, label: string, via: string}> Key (inbox:<id>, dolibarr, emailing or emailing:<id of the mailbox>) => sender
     */
    public function senders(User $user): array
    {
        $senders  = [];
        $emailing = [];
        if (self::inboxAvailable($user)) {
            $level = defined('InboxAccess::LEVEL_SEND') ? InboxAccess::LEVEL_SEND : 'send';
            foreach ((new InboxAccess($this->db))->getAccounts($user, $level) as $id => $account) {
                $email = strtolower(trim((string) $account->email));
                if (!isValidEmail($email)) {
                    continue;
                }
                $sender                                 = ['email' => $email, 'name' => $this->accountName($account, $user), 'label' => trim((string) $account->label) ?: $email];
                $senders['inbox:' . $id]                = $sender + ['via' => 'inbox'];
                $emailing[self::EMAILING . ':' . $id] = $sender + ['via' => self::EMAILING];
            }
        }
        if (empty($senders)) {
            $sender = $this->companySender('MAIN_MAIL_EMAIL_FROM');
            if (!empty($sender)) {
                $senders[self::DOLIBARR] = $sender + ['via' => self::DOLIBARR];
            }
        }
        if (!self::emailingAvailable()) {
            return $senders;
        }

        // The sender of the mass mailings first; the general one when there is no other
        $sender = $this->companySender('MAILING_EMAIL_FROM');
        if (empty($sender) && empty($emailing)) {
            $sender = $this->companySender('MAIN_MAIL_EMAIL_FROM');
        }
        if (!empty($sender) && !in_array($sender['email'], array_column($emailing, 'email'), true)) {
            $emailing = [self::EMAILING => $sender + ['via' => self::EMAILING]] + $emailing;
        }

        return $senders + $emailing;
    }

    /**
     * Sender set in the setup of Dolibarr
     *
     * @param  string $constant Constant of the address: alone or "Name <address>"
     * @return array{email: string, name: string, label: string}|array{} Sender, empty without a usable address
     */
    private function companySender(string $constant): array
    {
        global $mysoc;

        $from  = getDolGlobalString($constant);
        $email = strtolower(trim(preg_match('/<([^<>]+)>/', $from, $matches) ? $matches[1] : $from));
        // Dolibarr is installed with addresses of domain.com: nobody set them
        if (!isValidEmail($email) || preg_match('/@domain\.com$/', $email)) {
            return [];
        }

        return ['email' => $email, 'name' => (string) $mysoc->name, 'label' => $email];
    }

    /**
     * Sender offered first: the one of the setup of the module, else the last one the user sent from. Without a sender in
     * the setup, a mass sending goes by the server made for it
     *
     * @param  array<string, array{email: string, name: string, label: string, via: string}> $senders Senders of senders()
     * @param  bool                                                                          $mass    Mass sending
     * @return string                                                                                 Key of senders(), empty without a sender
     */
    public static function defaultSender(array $senders, bool $mass = false): string
    {
        $setup = getDolGlobalString('DOLIAGENCY_DEFAULT_SENDER');
        if (isset($senders[$setup])) {
            return $setup;
        }

        $last = getDolUserString('DOLIAGENCY_SENDER');
        if ($mass) {
            $byEmailing = array_filter($senders, function ($sender) {
                return $sender['via'] === self::EMAILING;
            });
            foreach ([$last, str_replace('inbox:', self::EMAILING . ':', $last)] as $key) {
                if (isset($byEmailing[$key])) {
                    return $key;
                }
            }
            if (!empty($byEmailing)) {
                return (string) array_key_first($byEmailing);
            }
        }

        return isset($senders[$last]) ? $last : (string) array_key_first($senders);
    }

    /**
     * Name of a sender in a list of choices
     *
     * @param  array{email: string, name: string, label: string, via: string} $sender Sender
     * @return string                                                                 Name
     */
    public static function senderLabel(array $sender): string
    {
        global $langs;

        $label = ($sender['name'] !== '' ? $sender['name'] . ' · ' : '') . $sender['email'];

        return $sender['via'] === self::EMAILING ? $langs->transnoentities('AuditEmailSenderEmailing', $label) : $label;
    }

    /**
     * Name the mail is signed with: the user for his personal mailbox, else the label of a shared mailbox
     *
     * @param  object $account Mailbox of Inbox
     * @param  User   $user    User
     * @return string          Name
     */
    private function accountName(object $account, User $user): string
    {
        global $langs, $mysoc;

        if ((int) ($account->fk_user_owner ?? 0) === (int) $user->id) {
            return trim($user->getFullName($langs));
        }
        $label = trim((string) $account->label);

        return $label !== '' && strtolower($label) !== strtolower((string) $account->email) ? $label : (string) $mysoc->name;
    }

    /**
     * Send a mail
     *
     * @param  User   $user      User sending
     * @param  string $senderKey Key of senders()
     * @param  string $to        Recipient address
     * @param  string $subject   Subject
     * @param  string $html        Body in HTML
     * @param  array  $attachments Files: path, name, mime
     * @return bool                True when sent
     */
    public function send(User $user, string $senderKey, string $to, string $subject, string $html, array $attachments = []): bool
    {
        global $langs;

        $this->error     = '';
        $this->messageId = '';
        if (getDolGlobalString('MAIN_DISABLE_ALL_MAILS')) {
            $this->error = $langs->transnoentities('DoliAgencyMailsDisabled');
            return false;
        }
        $senders = $this->senders($user);
        if (!isset($senders[$senderKey])) {
            $this->error = $langs->transnoentities('DoliAgencyMailNoSender');
            return false;
        }
        $from = $senders[$senderKey];

        // A domain without a mail server: the mail would only come back as undeliverable
        $domain = substr((string) strrchr($to, '@'), 1);
        if (isValidMXRecord($domain) === 0) {
            $this->error = $langs->transnoentities('DoliAgencyMailNoMailServer', $domain);
            return false;
        }

        if ($from['via'] === 'inbox') {
            return $this->sendByInbox($user, (int) substr($senderKey, 6), $from, $to, $subject, $html, $attachments);
        }

        return $this->sendByDolibarr($from, $to, $subject, $html, $attachments, $from['via'] === self::EMAILING ? 'emailing' : 'standard');
    }

    /**
     * Send by the server of a mailbox of Inbox, then file the copy in its Sent folder
     *
     * @param  User                                              $user      User sending
     * @param  int                                               $accountId Mailbox
     * @param  array{email: string, name: string, label: string} $from      Sender
     * @param  string                                            $to        Recipient
     * @param  string                                            $subject   Subject
     * @param  string                                            $html        Body
     * @param  array                                             $attachments Files: path, name, mime
     * @return bool
     */
    private function sendByInbox(User $user, int $accountId, array $from, string $to, string $subject, string $html, array $attachments = []): bool
    {
        global $langs;

        $account = new InboxAccount($this->db);
        if ($account->fetch($accountId) <= 0) {
            $this->error = $langs->transnoentities('DoliAgencyMailNoSender');
            return false;
        }

        $builder          = new InboxMailBuilder();
        $builder->from    = ['email' => $from['email'], 'name' => $from['name']];
        $builder->to      = [['email' => $to, 'name' => '']];
        $builder->subject = $subject;
        $builder->html    = $html;
        if (!empty($attachments) && property_exists($builder, 'attachments')) {
            $builder->attachments = $attachments;
        }
        $built            = $builder->build();
        if (!is_array($built) || !isset($built['wire'], $built['raw']) || empty($built['recipients'])) {
            $this->error = (string) $builder->error;
            return false;
        }

        $error     = '';
        $connector = InboxConnectorFactory::forAccount($this->db, $account, $error);
        if (!is_object($connector) || !method_exists($connector, 'send')) {
            $this->error = $error !== '' ? $error : $langs->transnoentities('DoliAgencyMailNoConnection', $from['email']);
            return false;
        }
        if (method_exists($connector, 'can') && defined('InboxConnectorInterface::CAP_SEND') && !$connector->can(InboxConnectorInterface::CAP_SEND)) {
            $connector->disconnect();
            $this->error = $langs->transnoentities('DoliAgencyMailNoConnection', $from['email']);
            return false;
        }
        if (!$connector->send($built['wire'], ['from' => $from['email'], 'recipients' => $built['recipients']])) {
            $this->error = method_exists($connector, 'getError') ? (string) $connector->getError() : $langs->transnoentities('DoliAgencyMailRefused');
            $connector->disconnect();
            dol_syslog(__METHOD__ . ' mail not sent by ' . $from['email'] . ': ' . $this->error, LOG_WARNING);
            return false;
        }

        // The copy in Sent, as for a mail written in Inbox, unless the sending server files it itself
        $sentByServer = method_exists($account, 'sentCopyByServer') && $account->sentCopyByServer();
        if (!$sentByServer && class_exists('InboxComposer') && method_exists('InboxComposer', 'roleFolder') && method_exists($connector, 'importRaw')) {
            $sent = (string) (new InboxComposer($this->db))->roleFolder($account, 'sent');
            if ($sent !== '' && $connector->importRaw($sent, $built['raw'], ['\\Seen']) === null) {
                dol_syslog(__METHOD__ . ' copy in Sent failed', LOG_WARNING);
            }
        }
        $connector->disconnect();
        $this->messageId = (string) ($built['message_id'] ?? '');

        return true;
    }

    /**
     * Send by the mail setup of Dolibarr: the one of the everyday mails, or the one of the mass mailings
     *
     * @param  array{email: string, name: string, label: string} $from    Sender
     * @param  string                                            $to      Recipient
     * @param  string                                            $subject Subject
     * @param  string                                            $html        Body
     * @param  array                                             $attachments Files: path, name, mime
     * @param  string                                            $context     Mail setup: standard or emailing
     * @return bool
     */
    private function sendByDolibarr(array $from, string $to, string $subject, string $html, array $attachments = [], string $context = 'standard'): bool
    {
        require_once DOL_DOCUMENT_ROOT . '/core/class/CMailFile.class.php';

        $sender = $from['name'] !== '' ? $from['name'] . ' <' . $from['email'] . '>' : $from['email'];
        $page   = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>' . $html . '</body></html>';
        // Where the undeliverable mails of the mass mailings go
        $errorsTo = $context === 'emailing' ? getDolGlobalString('MAILING_EMAIL_ERRORSTO') : '';
        $errorsTo = isValidEmail($errorsTo) && !preg_match('/@domain\.com$/i', $errorsTo) ? $errorsTo : '';
        $mail     = new CMailFile($subject, $to, $sender, $page, array_column($attachments, 'path'), array_column($attachments, 'mime'), array_column($attachments, 'name'), '', '', 0, 1, $errorsTo, '', 'doliagency', '', $context);
        if (empty($mail->error) && $mail->sendfile()) {
            $this->messageId = trim((string) ($mail->msgid ?? ''), '<>');
            return true;
        }
        $this->error = trim(dol_string_nohtmltag((string) $mail->error));
        dol_syslog(__METHOD__ . ' mail not sent: ' . $this->error, LOG_WARNING);

        return false;
    }

    /**
     * Plain text of the proposed mail turned into HTML: escaped, paragraphs kept, addresses made clickable
     *
     * @param  string $text Plain text
     * @return string       HTML
     */
    public static function textToHtml(string $text): string
    {
        $paragraphs = preg_split("~\n{2,}~", trim(str_replace("\r", '', $text)));
        $html       = [];
        foreach ($paragraphs as $paragraph) {
            // Quotes stay as they are in a text: &apos; is not read by every mail client
            $escaped = htmlspecialchars($paragraph, ENT_NOQUOTES | ENT_HTML401, 'UTF-8');
            $escaped = preg_replace('~https?://[^\s<"\']+[^\s<"\'.,;:!?)\]]~u', '<a href="$0">$0</a>', $escaped);
            $html[]  = '<p>' . nl2br($escaped, false) . '</p>';
        }

        return implode("\n", $html);
    }
}
