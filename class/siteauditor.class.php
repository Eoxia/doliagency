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
 * \file    class/siteauditor.class.php
 * \ingroup doliagency
 * \brief   Technical audit engine of a public website
 */

// Load Dolibarr libraries
require_once DOL_DOCUMENT_ROOT . '/core/lib/geturl.lib.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';

// Load DoliAgency libraries
require_once __DIR__ . '/siteauditbrowser.class.php';
require_once __DIR__ . '/siteauditpagespeed.class.php';

/**
 * Audits the home page of a website and the pages of its menu, the way a visitor and Google see them
 *
 * Every finding is stored as a code with its parameters, not as a sentence: the card translates it in the
 * language of the reader. Titles, details and solutions are the lang keys Audit<Code>, Audit<Code>Detail and
 * Audit<Code>Solution
 */
class SiteAuditor
{
    public const CRIT = 'crit';
    public const WARN = 'warn';
    public const OK   = 'ok';
    public const INFO = 'info';

    /**
     * @var array<string, string> Audited domains and their Font Awesome icon, in the order of the report
     */
    public const CATEGORIES = [
        'https'    => 'fa-lock',
        'securite' => 'fa-shield-alt',
        'mobile'   => 'fa-mobile-alt',
        'ux'       => 'fa-mouse-pointer',
        'seo'      => 'fa-search',
        'legal'    => 'fa-balance-scale',
        'age'      => 'fa-clock',
        'perf'     => 'fa-bolt',
    ];

    /**
     * @var array<string, array{monthly: int, creation: int, max_sections: int}> Offers, from the smallest: the first one whose
     *      max_sections covers the sections of the menu of the site is recommended
     */
    public const OFFERS = [
        'landing'  => ['monthly' => 19, 'creation' => 500,  'max_sections' => 1],
        'vitrine'  => ['monthly' => 49, 'creation' => 990,  'max_sections' => 8],
        'illimite' => ['monthly' => 79, 'creation' => 1990, 'max_sections' => 10000],
    ];

    /**
     * @var int Commitment of the offers in months, used to value the opportunity
     */
    public const OFFER_COMMITMENT_MONTHS = 24;

    private const TIMEOUT_CONNECT    = 6;
    private const TIMEOUT_RESPONSE   = 12;
    private const MAX_IMAGES_WEIGHED = 40;
    private const IMAGES_TIME_BUDGET = 25;
    private const MAX_PAGES_LISTED   = 30;
    private const PAGES_VISITED      = 8;
    private const WORDS_EMPTY_PAGE   = 60;
    private const USER_AGENT         = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36 DoliAgencyAudit/1.0';

    private const CMP_SIGNATURES = [
        'tarteaucitron' => 'tarteaucitron', 'cookiebot' => 'Cookiebot', 'axeptio' => 'Axeptio',
        'complianz' => 'Complianz', 'cookieyes' => 'CookieYes', 'cookie-law-info' => 'CookieYes',
        'didomi' => 'Didomi', 'onetrust' => 'OneTrust', 'cookielaw.org' => 'OneTrust',
        'cookie-notice' => 'Cookie Notice', 'borlabs' => 'Borlabs', 'iubenda' => 'iubenda',
        'moove_gdpr' => 'GDPR Cookie Compliance', 'cmplz' => 'Complianz', 'usercentrics' => 'Usercentrics',
        'klaro' => 'Klaro', 'orejime' => 'Orejime', 'quantcast' => 'Quantcast', 'sirdata' => 'Sirdata',
        'cookie-consent' => 'Cookie consent', 'cookieconsent' => 'Cookie consent',
    ];

    private const TRACKERS = [
        'fonts.googleapis.com' => 'Google Fonts',
        'fonts.gstatic.com'    => 'Google Fonts',
        'googletagmanager.com' => 'Google Tag Manager',
        'google-analytics.com' => 'Google Analytics',
        'gtag('                => 'Google Analytics',
        'google.com/maps'      => 'Google Maps',
        'maps.google'          => 'Google Maps',
        'maps.googleapis.com'  => 'Google Maps',
        'connect.facebook.net' => 'Facebook Pixel',
        'youtube.com/embed'    => 'YouTube',
        'player.vimeo.com'     => 'Vimeo',
        'static.hotjar.com'    => 'Hotjar',
        'recaptcha'            => 'Google reCAPTCHA',
        'matomo'               => 'Matomo',
        'clarity.ms'           => 'Microsoft Clarity',
    ];

    private const CMS_SIGNATURES = [
        'WordPress'   => ['/wp-content/', '/wp-includes/'],
        'Joomla'      => ['/media/jui/', 'joomla'],
        'PrestaShop'  => ['prestashop'],
        'Shopify'     => ['cdn.shopify.com'],
        'Wix'         => ['static.wixstatic.com', 'wix.com'],
        'Drupal'      => ['/sites/default/files', 'drupal'],
        'Squarespace' => ['squarespace'],
        'Webflow'     => ['webflow'],
        'Jimdo'       => ['jimdo'],
    ];

    // Pages that do not count in the size of the site: legal pages, shop and account pages, other languages
    private const IGNORED_PAGES = '~mentions|legal|cgv|cgu|cguv|conditions|confidentialit|privacy|cookie|rgpd|gdpr|plan-du-site|sitemap|'
        . 'panier|cart|checkout|compte|account|login|connexion|wp-|feed|tag/|categor|author|page/\d|'
        . '^/(en|es|de|it|nl|pt|ca|oc)(/|$)|\.(xml|txt)$~i';

    private const FILE_EXTENSIONS = '~\.(jpg|jpeg|png|gif|pdf|webp|zip|svg)$~i';

    private const PHONE_FR = '~(?<!\d)(?:\+33[\s\x{00A0}]?|0)[1-9](?:[\s\x{00A0}.\-]?\d{2}){4}(?!\d)~u';

    /**
     * @var array<string, mixed> Result of the audit in progress
     */
    private array $result = [];

    /**
     * Normalize an address typed by hand: scheme added, host lowered, path kept
     *
     * @param  string $raw Address as typed (www.example.com, https://Example.com/page...)
     * @return string      Normalized URL, empty if nothing usable
     */
    public static function normalizeUrl(string $raw): string
    {
        $raw = trim(trim(trim($raw), '"'));
        if ($raw === '') {
            return '';
        }
        if (!preg_match('~^https?://~i', $raw)) {
            $raw = 'http://' . $raw;
        }
        $parts = parse_url($raw);
        if (empty($parts['host'])) {
            return '';
        }
        $host = strtolower($parts['host']) . (!empty($parts['port']) ? ':' . $parts['port'] : '');

        return strtolower($parts['scheme']) . '://' . $host . (!empty($parts['path']) ? $parts['path'] : '/');
    }

    /**
     * Domain of an address, without the www. prefix
     *
     * @param  string $url URL
     * @return string      Domain
     */
    public static function getDomain(string $url): string
    {
        $host = (string) parse_url(self::normalizeUrl($url), PHP_URL_HOST);

        return preg_replace('~^www\.~', '', strtolower($host));
    }

    /**
     * Audit a website
     *
     * @param  string               $rawUrl     Address of the site
     * @param  string               $captureDir Folder of the screenshots of the site, none taken when empty or when the
     *                                          server has no browser
     * @return array<string, mixed>             Result: findings, score, recommended offer and collected data
     */
    public function audit(string $rawUrl, string $captureDir = ''): array
    {
        $url  = self::normalizeUrl($rawUrl);
        $host = (string) parse_url($url, PHP_URL_HOST);

        $this->result = ['url' => $url, 'domain' => $host, 'date' => dol_now(), 'findings' => [], 'error' => null];

        global $langs;

        try {
            if ($host === '') {
                throw new RuntimeException($langs->transnoentities('AuditErrorInvalidAddress'));
            }
            if (gethostbyname($host) === $host && !filter_var($host, FILTER_VALIDATE_IP)) {
                throw new RuntimeException($langs->transnoentities('AuditErrorDomainNotFound', $host));
            }

            $https  = $this->checkHttps($host);
            $base   = ($https ? 'https://' : 'http://') . $host;
            $target = $base . (parse_url($url, PHP_URL_PATH) ?: '/');

            $response = $this->fetch($target);
            $this->result['response_time'] = $response['time'];
            $this->result['final_url']     = $response['url'];
            $this->result['http_status']   = $response['code'];
            if ($response['code'] >= 400) {
                $response = $this->fetch($base . '/');
            }
            if ($response['code'] == 0) {
                throw new RuntimeException($langs->transnoentities('AuditErrorNoResponse', $response['error'] ?: '-'));
            }
            if ($response['code'] >= 400) {
                throw new RuntimeException($langs->transnoentities('AuditErrorHttp', $response['code']));
            }
            if ($this->result['response_time'] > 2.5) {
                $this->add('perf', self::WARN, 'PerfSlowServer', [price2num($this->result['response_time'], 2)]);
            }

            $notFound = $this->fetch($base . '/page-introuvable-audit-404');
            $this->checkHeaders($response, $notFound['code'] > 0 ? $notFound['body'] : '');
            $this->result['html_weight'] = strlen($response['body']);

            [$dom, $imageSources] = $this->analysePage($response);
            $this->checkContact($dom);
            $this->explorePages($response['url']);
            $this->weighImages($imageSources);
            if ($captureDir !== '' && (SiteAuditBrowser::findProgram() !== '' || SiteAuditPageSpeed::isAvailable())) {
                $this->takeScreenshots($response['url'], $captureDir);
                $this->concludeScreenshots();
            } elseif ($captureDir !== '') {
                // Said on the card: the report goes without screenshots until a browser or a key of PageSpeed is set
                $this->result['captures_error'] = $langs->transnoentities('AuditCapturesNoSource');
            }
        } catch (Throwable $exception) {
            $this->result['error'] = dol_trunc($exception->getMessage(), 300, 'right', 'UTF-8', 1);
        }

        $this->computeScore();
        $this->recommendOffer();

        return $this->result;
    }

    /**
     * Add a finding
     *
     * @param  string            $category     Category code (https, securite...)
     * @param  string            $level        crit, warn, ok or info
     * @param  string            $code         Finding code: title is the lang key Audit<Code>
     * @param  array<int, mixed> $titleParams  Parameters of the title
     * @param  array<int, mixed> $detailParams Parameters of the detail (lang key Audit<Code>Detail)
     * @return void
     */
    private function add(string $category, string $level, string $code, array $titleParams = [], array $detailParams = []): void
    {
        $this->result['findings'][] = ['cat' => $category, 'level' => $level, 'code' => $code, 'tp' => $titleParams, 'dp' => $detailParams];
    }

    /**
     * GET or HEAD request through the Dolibarr curl wrapper, which refuses private and reserved addresses
     *
     * @param  string               $url    URL
     * @param  string               $method GET or HEAD
     * @return array<string, mixed>         code, url (final), headers (lower case keys), body, error, time
     */
    private function fetch(string $url, string $method = 'GET'): array
    {
        $start = microtime(true);

        // Addresses picked in the code of a page can be JSON escaped (https:\/\/...) or broken: the wrapper warns on them
        $host = (string) parse_url($url, PHP_URL_HOST);
        if (!preg_match('~^https?://~i', $url) || $host === '' || strpbrk($url, "\\ \t\r\n") !== false) {
            return ['code' => 0, 'url' => $url, 'headers' => [], 'body' => '', 'error' => 'Invalid URL', 'time' => 0.0];
        }

        $options = [CURLOPT_USERAGENT => self::USER_AGENT, CURLOPT_VERBOSE => false, CURLOPT_ENCODING => ''];
        if ($method == 'GET') {
            $options[CURLOPT_HEADER] = true;
        }
        $headers = ['Accept-Language: fr-FR,fr;q=0.9,en;q=0.5', 'Accept: text/html,application/xhtml+xml,*/*;q=0.8'];

        // The wrapper follows 301, 302, 303 and 307 but returns a 308: follow it here like a browser does
        $redirections = 5;
        do {
            $response = getURLContent($url, $method, '', 1, $headers, ['http', 'https'], 0, 0, self::TIMEOUT_CONNECT, self::TIMEOUT_RESPONSE, $options);
            // A host refused by the wrapper (unknown, private) comes back as a 400 with an error: it is no answer of the site
            $code = !empty($response['curl_error_no']) ? 0 : (int) ($response['http_code'] ?? 0);
            $next     = (string) ($response['redirect_url'] ?? '');
            if (in_array($code, [301, 302, 303, 307, 308]) && $next !== '') {
                $url = $next;
            }
            $redirections--;
        } while (in_array($code, [301, 302, 303, 307, 308]) && $next !== '' && $redirections > 0);

        $rawHeaders = $response['header'] ?? '';
        $body       = (string) ($response['content'] ?? '');
        if ($rawHeaders === '' && $code > 0 && !empty($response['header_size']) && $method == 'GET') {
            $rawHeaders = substr($body, 0, (int) $response['header_size']);
            $body       = (string) substr($body, (int) $response['header_size']);
        }

        // Only the last block of headers is the one of the page, the others are proxies or 100 Continue
        $blocks  = preg_split('~\r?\n\r?\n~', trim($rawHeaders));
        $headers = [];
        foreach (preg_split('~\r?\n~', (string) end($blocks)) as $line) {
            if (strpos($line, ':') !== false) {
                [$name, $value] = explode(':', $line, 2);
                $headers[strtolower(trim($name))] = trim($value);
            }
        }

        return [
            'code'    => $code,
            'url'     => (string) ($response['url'] ?? $url),
            'headers' => $headers,
            'body'    => $body,
            'error'   => (string) ($response['curl_error_msg'] ?? ''),
            'time'    => round(microtime(true) - $start, 2),
        ];
    }

    /**
     * Decode the body of a page to UTF-8
     *
     * @param  array<string, mixed> $response Response of fetch()
     * @return string                         HTML in UTF-8
     */
    private function decodeBody(array $response): string
    {
        $body    = $response['body'];
        $charset = '';
        if (preg_match('~charset=["\']?([\w-]+)~i', $response['headers']['content-type'] ?? '', $matches)) {
            $charset = $matches[1];
        } elseif (preg_match('~<meta[^>]+charset=["\']?([\w-]+)~i', substr($body, 0, 3000), $matches)) {
            $charset = $matches[1];
        }
        $charset = strtoupper($charset);
        if ($charset === '' || $charset === 'UTF-8' || $charset === 'UTF8') {
            return mb_check_encoding($body, 'UTF-8') ? $body : mb_convert_encoding($body, 'UTF-8', 'Windows-1252');
        }

        $converted = @mb_convert_encoding($body, 'UTF-8', $charset);

        return $converted !== false ? $converted : $body;
    }

    /**
     * Parse HTML into a DOM
     *
     * @param  string      $html HTML in UTF-8
     * @return DOMDocument       DOM
     */
    private function loadDom(string $html): DOMDocument
    {
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();

        return $dom;
    }

    /**
     * Text of a node, its pieces trimmed and joined by a space (like BeautifulSoup get_text(" ", strip=True))
     *
     * @param  DOMNode $node Node
     * @return string        Text
     */
    private function nodeText(DOMNode $node): string
    {
        $pieces = [];
        $xpath  = new DOMXPath($node instanceof DOMDocument ? $node : $node->ownerDocument);
        foreach ($xpath->query('.//text()[not(ancestor::script) and not(ancestor::style) and not(ancestor::template)]', $node) as $textNode) {
            $text = trim(str_replace("\u{00A0}", ' ', $textNode->nodeValue));
            if ($text !== '') {
                $pieces[] = $text;
            }
        }

        return preg_replace('~\s+~u', ' ', implode(' ', $pieces));
    }

    /**
     * Content of a meta tag, name compared without case
     *
     * @param  DOMXPath    $xpath XPath of the page
     * @param  string      $name  Meta name
     * @return string|null        Content, null when the tag is absent
     */
    private function metaContent(DOMXPath $xpath, string $name): ?string
    {
        foreach ($xpath->query('//meta[@name]') as $meta) {
            if (strtolower(trim($meta->getAttribute('name'))) === $name) {
                return trim($meta->getAttribute('content'));
            }
        }

        return null;
    }

    /**
     * Resolve a link against the URL of the page
     *
     * @param  string $base Page URL
     * @param  string $href Link
     * @return string       Absolute URL
     */
    private function resolveUrl(string $base, string $href): string
    {
        $href = trim($href);
        if ($href === '' || preg_match('~^[a-z][a-z0-9+.-]*:~i', $href)) {
            return $href;
        }
        $parts  = parse_url($base);
        $scheme = $parts['scheme'] ?? 'http';
        $origin = $scheme . '://' . ($parts['host'] ?? '') . (!empty($parts['port']) ? ':' . $parts['port'] : '');
        if (strpos($href, '//') === 0) {
            return $scheme . ':' . $href;
        }
        if ($href[0] === '/') {
            $path = $href;
        } elseif ($href[0] === '?' || $href[0] === '#') {
            $path = ($parts['path'] ?? '/') . $href;
        } else {
            $directory = preg_replace('~/[^/]*$~', '/', $parts['path'] ?? '/');
            $path      = $directory . $href;
        }

        // Remove the dot segments, query string kept apart
        $query = '';
        if (($position = strpos($path, '?')) !== false) {
            $query = substr($path, $position);
            $path  = substr($path, 0, $position);
        }
        $segments = [];
        foreach (explode('/', $path) as $segment) {
            if ($segment === '..') {
                array_pop($segments);
            } elseif ($segment !== '.') {
                $segments[] = $segment;
            }
        }

        return $origin . '/' . ltrim(implode('/', $segments), '/') . $query;
    }

    /**
     * Same site, www. or not
     *
     * @param  string $host     Host of a link
     * @param  string $siteHost Host of the site
     * @return bool             True when both are the same site
     */
    private function sameSite(string $host, string $siteHost): bool
    {
        return preg_replace('~^www\.~', '', strtolower($host)) === preg_replace('~^www\.~', '', strtolower($siteHost));
    }

    /**
     * Size in a readable form
     *
     * @param  int    $bytes Size in bytes
     * @return string        Size
     */
    private function formatSize(int $bytes): string
    {
        global $langs;

        // dol_print_size() never goes above kilobytes: 2.2 MB would read 2210 KB
        if ($bytes >= 1024 * 1024) {
            return price(round($bytes / 1024 / 1024, 1), 0, $langs, 0, 1, 1) . ' ' . $langs->trans('Mb');
        }

        return round($bytes / 1024) . ' ' . $langs->trans('Kb');
    }

    // ---------------------------------------------------------------- checks

    /**
     * HTTPS: certificate, redirection
     *
     * @param  string $host Host
     * @return bool         True when the site is audited over https
     */
    private function checkHttps(string $host): bool
    {
        $response = $this->fetch('https://' . $host . '/');
        if ($response['code'] == 0 || $response['code'] >= 500) {
            $this->add('https', self::CRIT, 'HttpsMissing');
            $this->result['https'] = 'absent';
            return false;
        }

        $certificate = $this->certificateInfo($host);
        if (!empty($certificate['invalid'])) {
            $this->add('https', self::CRIT, 'HttpsInvalidCertificate');
            $this->result['https'] = 'invalid';
            return false;
        }

        $this->result['https'] = 'ok';
        if ($certificate === null) {
            $this->add('https', self::OK, 'HttpsActive');
        } else {
            $this->result['certificate'] = $certificate;
            if ($certificate['days'] < 0) {
                $this->add('https', self::CRIT, 'HttpsCertificateExpired', [], [-$certificate['days']]);
                $this->result['https'] = 'invalid';
                return false;
            } elseif ($certificate['days'] < 15) {
                $this->add('https', self::WARN, 'HttpsCertificateExpiresSoon', [], [$certificate['days']]);
            } else {
                $this->add('https', self::OK, 'HttpsCertificateValid', [], [$certificate['issuer'] ?: '-', $certificate['days']]);
            }
        }

        $plain = $this->fetch('http://' . $host . '/');
        if ($plain['code'] > 0) {
            if (strpos($plain['url'], 'https://') === 0) {
                $this->add('https', self::OK, 'HttpsRedirect');
            } else {
                $this->add('https', self::WARN, 'HttpsNoRedirect');
            }
        }

        return true;
    }

    /**
     * Certificate of the site, read directly from the TLS handshake
     *
     * The chain is checked against the CA bundle of the server when it has one. When it has none (a Windows
     * development server, for instance), the certificate is still read and only judged on what can be seen:
     * expiry, host name and self-signature, otherwise every site would come out invalid
     *
     * @param  string                    $host Host
     * @return array<string, mixed>|null       days, issuer, invalid ; null when it can not be read
     */
    private function certificateInfo(string $host): ?array
    {
        $ip = gethostbyname($host);
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }

        $read = function (bool $verify) use ($host, $ip) {
            $context = stream_context_create(['ssl' => [
                'capture_peer_cert' => true,
                'verify_peer'       => $verify,
                'verify_peer_name'  => $verify,
                'SNI_enabled'       => true,
                'peer_name'         => $host,
            ]]);
            $socket = @stream_socket_client('ssl://' . $ip . ':443', $errorNumber, $errorMessage, self::TIMEOUT_CONNECT, STREAM_CLIENT_CONNECT, $context);
            if (!$socket) {
                return null;
            }
            $params = stream_context_get_params($socket);
            fclose($socket);

            return $params['options']['ssl']['peer_certificate'] ?? null;
        };

        $verified    = true;
        $certificate = $read(true);
        if ($certificate === null) {
            $verified    = false;
            $certificate = $read(false);
        }
        if ($certificate === null) {
            return null;
        }

        $info = openssl_x509_parse($certificate);
        if (!is_array($info)) {
            return null;
        }

        $days    = (int) floor(((int) $info['validTo_time_t'] - dol_now()) / 86400);
        $issuer  = (string) ($info['issuer']['O'] ?? ($info['issuer']['CN'] ?? ''));
        $invalid = false;
        if (!$verified) {
            $selfSigned = ($info['issuer'] ?? []) == ($info['subject'] ?? []);
            $invalid    = $selfSigned || !$this->certificateMatchesHost($info, $host);
        }

        return ['days' => $days, 'issuer' => $issuer, 'invalid' => $invalid];
    }

    /**
     * Host name covered by the certificate, wildcards included
     *
     * @param  array<string, mixed> $info Parsed certificate
     * @param  string               $host Host
     * @return bool                       True when covered
     */
    private function certificateMatchesHost(array $info, string $host): bool
    {
        $names = [];
        if (!empty($info['extensions']['subjectAltName'])) {
            foreach (explode(',', $info['extensions']['subjectAltName']) as $entry) {
                $entry = trim($entry);
                if (stripos($entry, 'DNS:') === 0) {
                    $names[] = strtolower(substr($entry, 4));
                }
            }
        }
        if (empty($names) && !empty($info['subject']['CN'])) {
            $names[] = strtolower($info['subject']['CN']);
        }
        foreach ($names as $name) {
            if ($name === $host || (strpos($name, '*.') === 0 && substr_count($host, '.') == substr_count($name, '.') && substr($host, strpos($host, '.')) === substr($name, 1))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Version numbers given away by the server, in its headers or on its error page
     *
     * @param  array<string, mixed> $response     Response of the home page
     * @param  string               $notFoundHtml HTML of a page that does not exist
     * @return void
     */
    private function checkHeaders(array $response, string $notFoundHtml): void
    {
        $leaks = [];
        foreach (['server', 'x-powered-by', 'x-aspnet-version'] as $name) {
            $value = $response['headers'][$name] ?? '';
            if (preg_match('~\d~', $value)) {
                $leaks[] = $name . ' : ' . $value;
            }
        }
        if (preg_match('~(Apache|nginx|Microsoft-IIS|LiteSpeed|PHP)/[\d.]+[^<]*~i', $notFoundHtml, $matches)) {
            $leaks[] = '404 : ' . dol_trunc(trim($matches[0]), 80, 'right', 'UTF-8', 1);
        }
        if (!empty($leaks)) {
            $this->add('securite', self::WARN, 'SecurityServerVersion', [], [implode(' · ', $leaks)]);
        }
        $this->result['server'] = $response['headers']['server'] ?? '';
        $this->result['php']    = $response['headers']['x-powered-by'] ?? '';
    }

    /**
     * Home page: technology, security, mobile, SEO, legal, age, size of the site
     *
     * @param  array<string, mixed>               $response Response of the home page
     * @return array{0: DOMDocument, 1: string[]}           DOM of the page and sources of its images
     */
    private function analysePage(array $response): array
    {
        $html     = $this->decodeBody($response);
        $lower    = mb_strtolower($html);
        $pageUrl  = $response['url'];
        $siteHost = (string) parse_url($pageUrl, PHP_URL_HOST);
        $scheme   = (string) parse_url($pageUrl, PHP_URL_SCHEME);
        $dom      = $this->loadDom($html);
        $xpath    = new DOMXPath($dom);

        // ----- CMS and technology
        $cms = '';
        foreach (self::CMS_SIGNATURES as $name => $signatures) {
            foreach ($signatures as $signature) {
                if (strpos($lower, $signature) !== false) {
                    $cms = $name;
                    break 2;
                }
            }
        }
        $generator = (string) $this->metaContent($xpath, 'generator');
        $this->result['cms']       = $cms ?: ($generator === '' ? 'HTML' : strtok($generator, ' '));
        $this->result['generator'] = $generator;
        if ($generator !== '' && preg_match('~\d~', $generator)) {
            $this->add('securite', self::WARN, 'SecurityCmsVersion', [], [$generator]);
        }
        if ($cms == 'WordPress') {
            preg_match_all('~/wp-content/plugins/([a-z0-9_-]+)/~', $lower, $matches);
            $plugins = array_values(array_unique($matches[1]));
            sort($plugins);
            $this->result['plugins'] = $plugins;
            $this->add('securite', self::INFO, 'SecurityWordPress', [], [count($plugins), !empty($plugins) ? ' : ' . implode(', ', array_slice($plugins, 0, 8)) : '']);
        } elseif ($this->result['cms'] == 'HTML') {
            $this->add('securite', self::INFO, 'SecurityStaticHtml');
        }

        if ($scheme == 'https') {
            preg_match_all('~(?:src|href)=["\'](http://[^"\']+)~i', $html, $matches);
            $mixed = array_filter(array_unique($matches[1]), function ($link) {
                return !preg_match('~(\.html|/)$~', $link);
            });
            if (!empty($mixed)) {
                $this->add('https', self::WARN, 'HttpsMixedContent', [], [count($mixed)]);
            }
        }

        $text   = $this->nodeText($dom);
        $emails = [];
        preg_match_all('~[\w.+-]+@[\w-]+\.[\w.]{2,}~u', $text, $matches);
        foreach ($matches[0] as $email) {
            $emails[] = $email;
        }
        foreach ($xpath->query('//a[starts-with(translate(@href, "MAILTO", "mailto"), "mailto:")]') as $link) {
            $emails[] = strtok(substr($link->getAttribute('href'), 7), '?');
        }
        $emails = array_unique(array_filter($emails, function ($email) {
            return $email !== '' && $email !== false && !preg_match('~\.(png|jpg|webp)$~i', $email);
        }));
        sort($emails);
        if (!empty($emails)) {
            $this->add('securite', self::WARN, 'SecurityEmailInClear', [], [implode(', ', array_slice($emails, 0, 3))]);
        }

        // ----- Mobile
        $this->result['viewport'] = $this->metaContent($xpath, 'viewport') !== null;
        if (!$this->result['viewport']) {
            $this->add('mobile', self::CRIT, 'MobileNoViewport');
        } else {
            $this->add('mobile', self::OK, 'MobileViewport');
        }

        // ----- SEO
        $titleNode = $xpath->query('//title')->item(0);
        $title     = $titleNode ? trim(preg_replace('~\s+~u', ' ', $titleNode->textContent)) : '';
        $this->result['title'] = $title;
        $titleLength           = mb_strlen($title);
        if ($title === '') {
            $this->add('seo', self::CRIT, 'SeoNoTitle');
        } elseif ($titleLength < 25) {
            $this->add('seo', self::WARN, 'SeoTitleTooShort', [], [$title, $titleLength]);
        } elseif ($titleLength > 70) {
            $this->add('seo', self::WARN, 'SeoTitleTooLong', [], [$titleLength]);
        } else {
            $this->add('seo', self::OK, 'SeoTitleOk', [], [$title]);
        }

        $description = (string) $this->metaContent($xpath, 'description');
        $this->result['description'] = $description;
        if ($description === '') {
            $this->add('seo', self::CRIT, 'SeoNoDescription');
        } else {
            $this->add('seo', self::OK, 'SeoDescriptionOk', [], [mb_strlen($description)]);
        }

        $headings = [];
        foreach ($xpath->query('//h1') as $heading) {
            $headings[] = $this->nodeText($heading);
        }
        $this->result['h1'] = $headings;
        if (empty($headings)) {
            $this->add('seo', self::WARN, 'SeoNoH1');
        } elseif (count($headings) == 1) {
            $this->add('seo', self::OK, 'SeoH1Ok', [], [dol_trunc($headings[0], 80, 'right', 'UTF-8', 1)]);
        }

        $images       = $xpath->query('//img');
        $withoutAlt   = 0;
        $imageSources = [];
        foreach ($images as $image) {
            if (trim($image->getAttribute('alt')) === '') {
                $withoutAlt++;
            }
            $source = $image->getAttribute('src') ?: $image->getAttribute('data-src');
            if ($source !== '' && strpos($source, 'data:') !== 0) {
                $imageSources[] = $this->resolveUrl($pageUrl, $source);
            }
        }
        $imageCount             = $images->length;
        $this->result['images'] = $imageCount;
        if ($imageCount > 0 && $withoutAlt / $imageCount > 0.3) {
            $this->add('seo', $withoutAlt == $imageCount ? self::CRIT : self::WARN, 'SeoImagesWithoutAlt', [$withoutAlt, $imageCount]);
        } elseif ($imageCount > 0) {
            $this->add('seo', self::OK, 'SeoImagesAltOk', [], [$imageCount - $withoutAlt, $imageCount]);
        }

        $words = $text === '' ? 0 : count(preg_split('~\s+~u', $text));
        $this->result['words'] = $words;
        if ($words < 150) {
            $this->add('seo', self::WARN, 'SeoLittleText', [], [$words]);
        } else {
            $this->add('seo', self::OK, 'SeoTextOk', [], [$words]);
        }

        $hasIcon = false;
        foreach ($xpath->query('//link[@rel]') as $link) {
            if (stripos($link->getAttribute('rel'), 'icon') !== false) {
                $hasIcon = true;
                break;
            }
        }
        if (!$hasIcon) {
            $favicon = $this->fetch($scheme . '://' . $siteHost . '/favicon.ico', 'HEAD');
            if ($favicon['code'] >= 400) {
                $this->add('seo', self::INFO, 'SeoNoFavicon');
            }
        }

        foreach (['robots' => ['/robots.txt'], 'sitemap' => ['/sitemap.xml', '/sitemap_index.xml', '/wp-sitemap.xml']] as $file => $paths) {
            $present = false;
            foreach ($paths as $path) {
                $fileResponse = $this->fetch($scheme . '://' . $siteHost . $path);
                if ($fileResponse['code'] == 200 && stripos(substr($fileResponse['body'], 0, 300), '<html') === false) {
                    $present = true;
                    break;
                }
            }
            $this->result[$file] = $present;
            $this->add('seo', $present ? self::OK : self::WARN, $present ? 'Seo' . ucfirst($file) . 'Ok' : 'SeoNo' . ucfirst($file));
        }

        // ----- Legal and cookies
        $links = [];
        foreach ($xpath->query('//a') as $link) {
            $links[] = [mb_strtolower($this->nodeText($link)), mb_strtolower($link->getAttribute('href'))];
        }
        $hasLink = function (array $keywords) use ($links): bool {
            foreach ($links as [$linkText, $linkHref]) {
                foreach ($keywords as $keyword) {
                    if (strpos($linkText, $keyword) !== false || strpos($linkHref, $keyword) !== false) {
                        return true;
                    }
                }
            }
            return false;
        };
        $this->result['legal_notice'] = $hasLink(['mentions', 'legal', 'légal', 'impressum']);
        $this->result['privacy']      = $hasLink(['confidentialit', 'privacy', 'donnees-personnelles', 'données personnelles', 'rgpd']);
        if (!$this->result['legal_notice']) {
            $this->add('legal', self::CRIT, 'LegalNoNotice');
        } else {
            $this->add('legal', self::OK, 'LegalNoticeOk');
        }
        if (!$this->result['privacy']) {
            $this->add('legal', self::WARN, 'LegalNoPrivacy');
        }

        $trackers = [];
        foreach (self::TRACKERS as $signature => $name) {
            if (strpos($lower, $signature) !== false) {
                $trackers[$name] = $name;
            }
        }
        $banners = [];
        foreach (self::CMP_SIGNATURES as $signature => $name) {
            if (strpos($lower, $signature) !== false) {
                $banners[$name] = $name;
            }
        }
        ksort($trackers);
        ksort($banners);
        $this->result['third_party_services'] = array_values($trackers);
        $this->result['cookie_banner']        = array_values($banners);
        if (!empty($trackers) && empty($banners)) {
            $this->add('legal', self::CRIT, 'LegalTrackersWithoutConsent', [], [implode(', ', $trackers)]);
        } elseif (empty($banners)) {
            $this->add('legal', self::INFO, 'LegalNoCookieBanner');
        } else {
            $this->add('legal', self::OK, 'LegalCookieBannerOk', [], [implode(', ', $banners)]);
        }
        if (isset($trackers['Google Fonts'])) {
            $this->add('legal', self::WARN, 'LegalGoogleFonts');
        }

        // ----- Age and technology
        $currentYear  = (int) dol_print_date(dol_now(), '%Y');
        $modifiedYear = 0;
        if (!empty($response['headers']['last-modified']) && ($modified = strtotime($response['headers']['last-modified']))) {
            $modifiedYear                  = (int) date('Y', $modified);
            $this->result['last_modified'] = dol_print_date($modified, 'day');
        }
        preg_match_all('~(?:©|&copy;|copyright)\s*(?:\d{4}\s*[-–]\s*)?((?:19|20)\d{2})~iu', $html, $matches);
        $copyright                 = !empty($matches[1]) ? max(array_map('intval', $matches[1])) : 0;
        $this->result['copyright'] = $copyright ?: null;
        $reference                 = $copyright ?: $modifiedYear;
        if ($modifiedYear && $currentYear - $modifiedYear >= 3) {
            $this->add('age', self::CRIT, 'AgeNotModified', [$this->result['last_modified']], [$currentYear - $modifiedYear]);
        } elseif ($copyright && $currentYear - $copyright >= 3) {
            $this->add('age', self::WARN, 'AgeOldCopyright', [$copyright]);
        } elseif ($reference) {
            $this->add('age', self::OK, 'AgeRecent', [], [$reference]);
        }

        $outdated = [];
        if ($xpath->query('//font|//center|//marquee|//frameset|//frame')->length > 0) {
            $outdated[] = 'AgeTechObsoleteTags';
        }
        if (preg_match('~<!doctype html public~i', $html)) {
            $outdated[] = 'AgeTechHtml4';
        }
        if (preg_match('~\.swf|shockwave~', $lower)) {
            $outdated[] = 'AgeTechFlash';
        }
        if ($xpath->query('//table')->length >= 3 && $xpath->query('//main')->length == 0) {
            $outdated[] = 'AgeTechTables';
        }
        if (!empty($outdated)) {
            $this->add('age', self::WARN, 'AgeOldTechnologies', [], [$outdated]);
        }

        // ----- Internal pages and size of the site
        $internal = ['/' => '/'];
        foreach ($xpath->query('//a[@href]') as $link) {
            $target = $this->resolveUrl($pageUrl, (string) strtok($link->getAttribute('href'), '#'));
            $parts  = parse_url($target);
            $path   = $parts['path'] ?? '/';
            if (!empty($parts['host']) && $this->sameSite($parts['host'], $siteHost) && !preg_match(self::FILE_EXTENSIONS, $path) && !preg_match('~^/wp-(admin|login)~', $path)) {
                $path            = rtrim($path, '/') ?: '/';
                $internal[$path] = $path;
            }
        }
        unset($internal['/index.html'], $internal['/index.php']);
        ksort($internal);
        $this->result['pages'] = array_slice(array_values($internal), 0, self::MAX_PAGES_LISTED);
        $this->result['blog']  = (bool) preg_match('~/(blog|actualites?|news)\b~', implode(' ', $internal));

        // Size of the site: sections of the main menu, or pages linked from the menu when no section list is found
        $menu                       = $this->menuPages($xpath, $pageUrl, $siteHost);
        $sections                   = $this->menuSections($xpath, $pageUrl, $siteHost);
        $this->result['menu_pages'] = $menu;
        $this->result['sections']   = $sections;
        $this->result['nb_pages']   = count($sections) >= 2 ? count($sections) : max(1, count($menu));

        // ----- Images to weigh
        preg_match_all('~url\([\'"]?([^\'")]+\.(?:jpe?g|png|gif|webp))~i', $html, $matches);
        foreach ($matches[1] as $source) {
            $imageSources[] = $this->resolveUrl($pageUrl, $source);
        }

        return [$dom, array_values(array_unique($imageSources))];
    }

    /**
     * Phone number that can be tapped on a phone
     *
     * @param  DOMDocument $dom DOM of the home page
     * @return void
     */
    private function checkContact(DOMDocument $dom): void
    {
        $xpath   = new DOMXPath($dom);
        $text    = $this->nodeText($dom);
        $telLink = $xpath->query('//a[starts-with(translate(@href, "TEL", "tel"), "tel:")]')->length > 0;
        $number  = preg_match(self::PHONE_FR, $text, $matches) ? $matches[0] : '';
        if ($number !== '' && !$telLink) {
            $this->add('ux', self::WARN, 'UxPhoneNotClickable', [], [$number]);
        } elseif ($telLink) {
            $this->add('ux', self::OK, 'UxPhoneClickable');
        } elseif ($xpath->query('//a[starts-with(translate(@href, "MAILTO", "mailto"), "mailto:")]')->length == 0) {
            $this->add('ux', self::INFO, 'UxNoPhone');
        }
    }

    /**
     * Visit the pages of the menu: duplicate titles, missing descriptions and H1, nearly empty pages
     *
     * @param  string $homeUrl Final URL of the home page
     * @return void
     */
    private function explorePages(string $homeUrl): void
    {
        $visited = [[
            'path'        => '/',
            'title'       => $this->result['title'] ?? '',
            'description' => !empty($this->result['description']),
            'h1'          => !empty($this->result['h1']),
            'words'       => $this->result['words'] ?? 0,
        ]];
        $pages = array_filter($this->result['menu_pages'] ?? [], function ($path) {
            return $path != '/' && !preg_match('~^/(blog|actualites?|news|articles?)$~', $path);
        });
        foreach (array_slice(array_values($pages), 0, self::PAGES_VISITED) as $path) {
            $response = $this->fetch($this->resolveUrl($homeUrl, $path));
            if ($response['code'] == 0 || $response['code'] >= 400 || strpos($response['headers']['content-type'] ?? 'html', 'html') === false) {
                continue;
            }
            $dom         = $this->loadDom($this->decodeBody($response));
            $xpath       = new DOMXPath($dom);
            $titleNode   = $xpath->query('//title')->item(0);
            $title       = $titleNode ? trim(preg_replace('~\s+~u', ' ', $titleNode->textContent)) : '';
            $description = false;
            foreach ($xpath->query('//meta[@name][@content]') as $meta) {
                if (strtolower(trim($meta->getAttribute('name'))) === 'description') {
                    $description = true;
                }
            }
            $hasH1 = $xpath->query('//h1')->length > 0;
            foreach (iterator_to_array($xpath->query('//script|//style|//noscript|//nav|//header|//footer')) as $node) {
                if ($node->parentNode) {
                    $node->parentNode->removeChild($node);
                }
            }
            $text      = $this->nodeText($dom);
            $visited[] = ['path' => $path, 'title' => $title, 'description' => $description, 'h1' => $hasH1, 'words' => $text === '' ? 0 : count(preg_split('~\s+~u', $text))];
        }
        $this->result['visited_pages'] = $visited;
        if (count($visited) < 2) {
            return;
        }

        $titles = [];
        foreach ($visited as $page) {
            if (trim($page['title']) !== '') {
                $titles[] = mb_strtolower(trim($page['title']));
            }
        }
        $duplicates = count($titles) - count(array_unique($titles));
        if (!empty($titles) && count(array_unique($titles)) == 1 && count($titles) >= 3) {
            $this->add('seo', self::CRIT, 'SeoSameTitleEverywhere', [], [dol_trunc($visited[0]['title'], 60, 'right', 'UTF-8', 1), count($titles)]);
        } elseif ($duplicates) {
            $this->add('seo', self::WARN, 'SeoDuplicateTitles', [$duplicates + 1]);
        } else {
            $this->add('seo', self::OK, 'SeoUniqueTitles', [], [count($titles)]);
        }

        $others    = array_slice($visited, 1);
        $pageNames = function (array $pages, int $max, bool $withWords = false): string {
            $names = [];
            foreach (array_slice($pages, 0, $max) as $page) {
                $names[] = $this->pageName($page['path']) . ($withWords ? ' (' . $page['words'] . ')' : '');
            }
            return implode(', ', $names);
        };
        $withoutDescription = array_filter($others, function ($page) {
            return !$page['description'];
        });
        if (!empty($withoutDescription) && count($visited) > 2) {
            $this->add('seo', self::WARN, 'SeoPagesWithoutDescription', [count($withoutDescription), count($others)], [$pageNames($withoutDescription, 5)]);
        }
        $withoutH1 = array_filter($others, function ($page) {
            return !$page['h1'];
        });
        if (!empty($withoutH1)) {
            $this->add('seo', self::WARN, 'SeoPagesWithoutH1', [count($withoutH1)], [$pageNames($withoutH1, 5)]);
        }
        $empty = array_filter($others, function ($page) {
            return $page['words'] < self::WORDS_EMPTY_PAGE && !preg_match('~contact|galerie|photo|portfolio~i', $page['path']);
        });
        if (!empty($empty)) {
            $this->add('ux', self::WARN, 'UxEmptyPages', [count($empty)], [$pageNames($empty, 4, true)]);
        }
    }

    /**
     * Readable name of a page from its path
     *
     * @param  string $path Path
     * @return string       Name
     */
    private function pageName(string $path): string
    {
        $segments = explode('/', trim($path, '/'));
        $name     = preg_replace('~\.(html?|php)$~i', '', (string) end($segments));
        $name     = trim(preg_replace('~[-_]+~', ' ', $name));

        return dol_trunc(dol_ucfirst(mb_strtolower($name)), 40, 'right', 'UTF-8', 1);
    }

    /**
     * Weight of the images of the home page
     *
     * @param  string[] $sources Image URLs
     * @return void
     */
    private function weighImages(array $sources): void
    {
        $weights = [];
        $start   = microtime(true);
        foreach (array_slice($sources, 0, self::MAX_IMAGES_WEIGHED) as $source) {
            if (microtime(true) - $start > self::IMAGES_TIME_BUDGET) {
                break;
            }
            $response = $this->fetch($source, 'HEAD');
            if ($response['code'] == 0 || $response['code'] >= 400) {
                continue;
            }
            $size = (int) ($response['headers']['content-length'] ?? 0);
            if (!$size) {
                $size = strlen($this->fetch($source)['body']);
            }
            $weights[$source] = $size;
        }

        $total = array_sum($weights);
        $this->result['images_weight'] = $total;
        if (empty($weights)) {
            return;
        }
        arsort($weights);
        $heaviest = (string) array_key_first($weights);
        $this->result['heaviest_image'] = ['url' => $heaviest, 'size' => $weights[$heaviest]];
        if ($total > 3 * 1024 * 1024) {
            $this->add('perf', self::CRIT, 'PerfHeavyImagesCritical', [$this->formatSize($total)], [$this->formatSize($weights[$heaviest])]);
        } elseif ($total > 1.5 * 1024 * 1024 || $weights[$heaviest] > 500 * 1024) {
            $this->add('perf', self::WARN, 'PerfHeavyImages', [$this->formatSize($total)], [$this->formatSize($weights[$heaviest])]);
        } else {
            $this->add('perf', self::OK, 'PerfImagesOk', [$this->formatSize($total)]);
        }
    }

    // ---------------------------------------------------------------- menu

    /**
     * Paths of the links of a set of nodes, legal pages, files, other sites and blog articles left out
     *
     * @param  iterable<DOMElement>  $links    Link nodes
     * @param  string                $pageUrl  URL of the page
     * @param  string                $siteHost Host of the site
     * @return array<string, string>           Paths
     */
    private function paths(iterable $links, string $pageUrl, string $siteHost): array
    {
        $paths = [];
        foreach ($links as $link) {
            $href = $link->getAttribute('href');
            if (preg_match('~^(mailto:|tel:|javascript:)~i', $href)) {
                continue;
            }
            $parts = parse_url($this->resolveUrl($pageUrl, (string) strtok($href, '#')));
            $path  = $parts['path'] ?? '/';
            if (empty($parts['host']) || !$this->sameSite($parts['host'], $siteHost) || preg_match(self::FILE_EXTENSIONS, $path)) {
                continue;
            }
            $path = rtrim($path, '/') ?: '/';
            if (in_array($path, ['/index.html', '/index.php', '/accueil', '/home'])) {
                $path = '/';
            }
            if (preg_match(self::IGNORED_PAGES, $path)) {
                continue;
            }
            // A blog article is not a page of the site: only /blog is kept
            if (preg_match('~^/(blog|actualites?|news|articles?)(/|-\d)~i', $path, $matches)) {
                $path = '/' . $matches[1];
            }
            $paths[$path] = $path;
        }

        return $paths;
    }

    /**
     * Navigation zones of the page
     *
     * @param  DOMXPath     $xpath XPath of the page
     * @return DOMElement[]        Zones
     */
    private function navigationZones(DOMXPath $xpath): array
    {
        $zones = iterator_to_array($xpath->query('//nav|//header|//*[@role="navigation"]'));
        foreach ($xpath->query('//ul[@id]|//div[@id]') as $node) {
            if (preg_match('~menu|nav~i', $node->getAttribute('id'))) {
                $zones[] = $node;
            }
        }

        return $zones;
    }

    /**
     * Pages linked from the menu, or from the whole page when no menu is recognized
     *
     * @param  DOMXPath $xpath    XPath of the page
     * @param  string   $pageUrl  URL of the page
     * @param  string   $siteHost Host of the site
     * @return string[]           Paths
     */
    private function menuPages(DOMXPath $xpath, string $pageUrl, string $siteHost): array
    {
        $links = [];
        foreach ($this->navigationZones($xpath) as $zone) {
            foreach ($xpath->query('.//a[@href]', $zone) as $link) {
                $links[] = $link;
            }
        }
        $pages = $this->paths($links, $pageUrl, $siteHost);
        if (count($pages) <= 1) {
            $pages = $this->paths($xpath->query('//a[@href]'), $pageUrl, $siteHost);
        }
        $pages['/'] = '/';
        ksort($pages);

        return array_values($pages);
    }

    /**
     * First level entries of the main menu (drop-down sub-menus do not count)
     *
     * @param  DOMXPath $xpath    XPath of the page
     * @param  string   $pageUrl  URL of the page
     * @param  string   $siteHost Host of the site
     * @return string[]           Section names
     */
    private function menuSections(DOMXPath $xpath, string $pageUrl, string $siteHost): array
    {
        $best = [];
        foreach ($this->navigationZones($xpath) as $zone) {
            $lists = $zone->nodeName == 'ul' ? [$zone] : iterator_to_array($xpath->query('.//ul', $zone));
            foreach ($lists as $list) {
                if ($xpath->query('ancestor::li', $list)->length > 0) {
                    continue;
                }
                $entries = [];
                foreach ($xpath->query('./li', $list) as $item) {
                    $link = $xpath->query('.//a', $item)->item(0);
                    $text = mb_strtolower($this->nodeText($link ?: $item));
                    if ($text === '' || in_array($text, ['more', 'plus', '…', '...', 'menu'])) {
                        continue;
                    }
                    $href = $link ? $link->getAttribute('href') : '';
                    if ($href !== '' && !preg_match('~^(#|javascript:)~i', $href)) {
                        $parts = parse_url($this->resolveUrl($pageUrl, $href));
                        if (!empty($parts['host']) && !$this->sameSite($parts['host'], $siteHost)) {
                            continue;
                        }
                        if (preg_match(self::IGNORED_PAGES, rtrim($parts['path'] ?? '/', '/') ?: '/')) {
                            continue;
                        }
                    }
                    $entries[$text] = $text;
                }
                if (count($entries) > count($best)) {
                    $best = $entries;
                }
            }
        }

        return array_values($best);
    }

    // ---------------------------------------------------------------- screenshots

    /**
     * Screenshots of the home page on a computer, a phone and a tablet, with what only a browser measures: the width
     * of the page on a phone and on a tablet
     *
     * @param  string $url Address of the home page, after its redirections
     * @param  string $dir Folder of the screenshots
     * @return void
     */
    private function takeScreenshots(string $url, string $dir): void
    {
        // Besides the three screens, the parts of the page that prove a finding: the heaviest image, the copyright
        $targets = ['image' => (string) ($this->result['heaviest_image']['url'] ?? ''), 'copyright' => (string) ($this->result['copyright'] ?? '')];
        // A browser on the server, else the screenshots of Google PageSpeed: without the measures only a browser takes
        if (SiteAuditBrowser::findProgram() !== '') {
            $shots = (new SiteAuditBrowser())->capture($url, $dir, $targets);
            $this->result['captures_source'] = 'browser';
        } else {
            $shots = (new SiteAuditPageSpeed())->capture($url, $dir, $targets);
            $this->result['captures_source'] = 'pagespeed';
        }

        $this->result['captures']       = $shots['files'];
        $this->result['captures_date']  = dol_now();
        $this->result['action_button']  = $shots['action_button'];
        $this->result['copyright_text'] = $shots['copyright_text'];
        if ($shots['small_text'] !== null) {
            $this->result['small_text'] = $shots['small_text'];
        }
        if ($shots['error'] !== '') {
            $this->result['captures_error'] = $shots['error'];
        }

        $phoneWidth = SiteAuditBrowser::SCREENS['mobile'][0];
        $mobile     = $shots['widths']['mobile'] ?? [];
        if (count($mobile) == 2) {
            $this->result['mobile_width'] = $mobile;
            // Without a viewport, the page is already known as not made for phones
            if (max($mobile) > $phoneWidth + 20 && !empty($this->result['viewport'])) {
                $this->add('mobile', self::CRIT, 'MobileOverflow', [], [max($mobile), $phoneWidth]);
            }
        }

        $tablet = $shots['widths']['tablet'] ?? [];
        if (count($tablet) == 2) {
            $this->result['tablet_width'] = $tablet;
            if ($tablet[0] > $tablet[1] + 20) {
                $this->add('mobile', self::WARN, 'MobileTabletOverflow', [], [$tablet[1], $tablet[0]]);
            } elseif (!empty($this->result['captures']['tablet'])) {
                // Of no use in the report when the site fits a tablet
                dol_delete_file($dir . '/' . $this->result['captures']['tablet']);
                unset($this->result['captures']['tablet']);
            }
        }
    }

    /**
     * Findings drawn from the screenshots: an action button on the first screen, the size of the text on a phone
     *
     * @return void
     */
    private function concludeScreenshots(): void
    {
        $buttons = $this->result['action_button'] ?? [];
        if (array_key_exists('desktop', $buttons) && array_key_exists('mobile', $buttons)) {
            if ($buttons['desktop'] === '' && $buttons['mobile'] === '') {
                $this->add('ux', self::WARN, 'UxNoActionButton');
            } elseif ($buttons['mobile'] === '') {
                $this->add('ux', self::WARN, 'UxNoMobileActionButton', [], [$buttons['desktop']]);
            } else {
                $this->add('ux', self::OK, 'UxActionButton', [], [$buttons['mobile']]);
            }
        }

        $smallText = $this->result['small_text'] ?? null;
        $mobileKo  = !empty(array_filter($this->result['findings'], function ($finding) {
            return $finding['cat'] == 'mobile' && $finding['level'] == self::CRIT;
        }));
        if ($smallText !== null && $smallText > 0.3 && !$mobileKo) {
            $this->add('mobile', self::WARN, 'MobileSmallText', [], [round($smallText * 100)]);
        }
    }

    // ---------------------------------------------------------------- results

    /**
     * Score out of 100: 10 points per critical finding, 3 per finding to improve
     *
     * @return void
     */
    private function computeScore(): void
    {
        $critical = 0;
        $warnings = 0;
        foreach ($this->result['findings'] as $finding) {
            if ($finding['level'] == self::CRIT) {
                $critical++;
            } elseif ($finding['level'] == self::WARN) {
                $warnings++;
            }
        }
        $this->result['score']   = max(0, min(100, 100 - 10 * $critical - 3 * $warnings));
        $this->result['nb_crit'] = $critical;
        $this->result['nb_warn'] = $warnings;
    }

    /**
     * Offer recommended from the number of sections of the menu
     *
     * @return void
     */
    private function recommendOffer(): void
    {
        $pages = (int) ($this->result['nb_pages'] ?? 1);
        $code  = array_key_last(self::OFFERS);
        foreach (self::OFFERS as $offerCode => $offer) {
            if ($pages <= $offer['max_sections']) {
                $code = $offerCode;
                break;
            }
        }
        $this->result['offer'] = $code;
    }
}
