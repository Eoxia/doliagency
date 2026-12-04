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
 * \file    class/siteauditbrowser.class.php
 * \ingroup doliagency
 * \brief   Screenshots of a website in a headless Chrome or Edge, driven by its DevTools protocol
 */

// Load Dolibarr libraries
require_once DOL_DOCUMENT_ROOT . '/core/lib/files.lib.php';

/**
 * Opens a site in a headless Chromium browser on three screens (computer, phone, tablet), takes a screenshot of each
 * and measures what only a browser sees: the width of the page, the action button of the first screen and the size
 * of the text on a phone. The browser is driven over its DevTools protocol, the one Playwright uses, through a
 * WebSocket written here: no library needed, only a Chrome, Chromium or Edge installed on the server
 */
class SiteAuditBrowser
{
    /**
     * @var array<string, array{0: int, 1: int, 2: bool}> Screens: width and height in CSS pixels, phone or not
     */
    public const SCREENS = [
        'desktop' => [1366, 800, false],
        'mobile'  => [375, 812, true],
        'tablet'  => [768, 1024, false],
    ];

    /**
     * @var string[] Names of the programs accepted as browser in the setup
     */
    public const PROGRAMS = [
        'chrome', 'chrome.exe', 'chromium', 'chromium.exe', 'chromium-browser', 'google-chrome', 'google-chrome-stable', 'google chrome',
        'msedge', 'msedge.exe', 'microsoft-edge', 'microsoft-edge-stable', 'headless_shell', 'headless_shell.exe',
        'chrome-headless-shell', 'chrome-headless-shell.exe',
    ];

    private const MOBILE_USER_AGENT = 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Mobile Safari/537.36';

    private const START_TIMEOUT  = 20;
    private const LOAD_TIMEOUT   = 30;
    private const IDLE_TIMEOUT   = 5;
    private const SETTLE_DELAY   = 1;
    private const PROFILE_PREFIX = 'browser-';
    private const PROFILE_MAX_AGE = 3600;

    /**
     * @var string First button of the first screen that asks for an action (quote, booking, call...), empty if none
     */
    private const JS_ACTION_BUTTON = <<<'JS'
() => {
  const fort = /devis|r[ée]serv|rendez|appel|appelez|commander|demander|acheter|estimation|contactez/i;
  const H = window.innerHeight;
  for (const e of document.querySelectorAll('a,button,input[type=submit]')) {
    const r = e.getBoundingClientRect();
    if (!r.width || !r.height || r.top > H || r.bottom < 0) continue;
    const s = getComputedStyle(e);
    if (s.visibility === 'hidden' || s.display === 'none' || s.opacity === '0') continue;
    const href = e.getAttribute('href') || '';
    const label = (e.innerText || e.value || e.getAttribute('aria-label') || '').replace(/\s+/g, ' ').trim();
    const t = label + ' ' + href;
    const nom = (label || href.replace(/^tel:/i, '')).slice(0, 40);
    if (fort.test(t) || /^tel:/i.test(href)) return nom;
    const fond = s.backgroundColor;
    if (/contact/i.test(t) && fond && fond !== 'rgba(0, 0, 0, 0)' && fond !== 'transparent') return nom;
  }
  return '';
}
JS;

    /**
     * @var string Share of the text (in characters) smaller than 12 px on the screen
     */
    private const JS_SMALL_TEXT = <<<'JS'
() => {
  const k = Math.min(1, screen.width / window.innerWidth);
  let tot = 0, petit = 0;
  const w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
  let n;
  while ((n = w.nextNode())) {
    const t = n.textContent.trim();
    if (t.length < 3) continue;
    const e = n.parentElement, r = e.getBoundingClientRect();
    if (!r.width || !r.height) continue;
    const fs = parseFloat(getComputedStyle(e).fontSize) * k;
    tot += t.length; if (fs < 12) petit += t.length;
  }
  return tot ? petit / tot : 0;
}
JS;

    /**
     * @var string Bring the copyright of a year to the middle of the screen and frame it in red, returning its text
     */
    private const JS_COPYRIGHT = <<<'JS'
(year) => {
  if (!year) return '';
  let target = null;
  const w = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
  let n;
  while ((n = w.nextNode())) {
    const e = n.parentElement, t = e ? e.textContent : '';
    if (t.length < 300 && /©|copyright/i.test(t) && t.includes(year) && e.getBoundingClientRect().width) target = e;
  }
  if (!target) return '';
  target.scrollIntoView({block: 'center'});
  // Framed from the inside: the copyright is often at the very bottom of the screen
  window.doliagencyFramed = [target, target.getAttribute('style')];
  target.style.boxShadow = 'inset 0 0 0 3px #ED5958';
  target.style.background = 'rgba(237, 89, 88, 0.15)';
  return (target.innerText || '').replace(/\s+/g, ' ').trim().slice(0, 80);
}
JS;

    /**
     * @var string Bring an image of the page to the middle of the screen and frame it in red, false when it is not shown
     */
    private const JS_IMAGE = <<<'JS'
(url) => {
  const path = new URL(url, location.href).pathname, file = path.split('/').pop();
  const match = (src) => !!src && (src.includes(path) || (file.length > 4 && src.includes(file)));
  let target = null;
  for (const img of document.querySelectorAll('img')) {
    if ([img.currentSrc, img.src, img.getAttribute('srcset'), img.getAttribute('data-src'), img.getAttribute('data-lazy-src')].some(match)) {
      const r = img.getBoundingClientRect();
      if (r.width > 20 && r.height > 20) { target = img; break; }
    }
  }
  if (!target) {
    for (const e of document.body.querySelectorAll('*')) {
      const bg = getComputedStyle(e).backgroundImage;
      if (bg && bg !== 'none' && match(bg) && e.getBoundingClientRect().width > 20) { target = e; break; }
    }
  }
  if (!target) return false;
  target.scrollIntoView({block: 'center'});
  target.style.outline = '6px solid #ED5958';
  target.style.outlineOffset = '-6px';
  return true;
}
JS;

    /**
     * @var resource|null Process of the browser
     */
    private $process = null;

    /**
     * @var resource|null WebSocket to the browser
     */
    private $socket = null;

    /**
     * @var string Profile folder of the browser, removed at the end
     */
    private string $profile = '';

    /**
     * @var int Last id of a DevTools command
     */
    private int $lastId = 0;

    /**
     * @var array<int, array<string, mixed>> Events received while waiting for something else
     */
    private array $events = [];

    /**
     * Browser program: the one of the setup, else the first one found at a usual place, empty if none
     *
     * @return string Path of the program
     */
    public static function findProgram(): string
    {
        if (!function_exists('proc_open')) {
            return '';
        }

        $configured = getDolGlobalString('DOLIAGENCY_BROWSER_PATH');
        if ($configured !== '') {
            return self::isAcceptedProgram($configured) ? $configured : '';
        }

        foreach (self::usualPlaces() as $path) {
            if (@is_file($path)) {
                return $path;
            }
        }

        return '';
    }

    /**
     * Whether a path is a browser program that can be used: an existing file named like Chrome, Chromium or Edge
     *
     * @param  string $path Path
     * @return bool         Accepted
     */
    public static function isAcceptedProgram(string $path): bool
    {
        $name = strtolower(basename(str_replace('\\', '/', $path)));

        return in_array($name, self::PROGRAMS, true) && @is_file($path);
    }

    /**
     * Usual places of Chrome, Chromium and Edge
     *
     * @return string[] Paths
     */
    private static function usualPlaces(): array
    {
        if (DIRECTORY_SEPARATOR !== '\\') {
            return [
                '/usr/bin/chromium', '/usr/bin/chromium-browser', '/usr/bin/google-chrome', '/usr/bin/google-chrome-stable',
                '/usr/local/bin/chromium', '/snap/bin/chromium', '/usr/bin/microsoft-edge', '/usr/bin/microsoft-edge-stable',
                '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', '/Applications/Chromium.app/Contents/MacOS/Chromium',
            ];
        }

        $places = [];
        $roots  = [getenv('ProgramFiles') ?: 'C:\\Program Files', getenv('ProgramFiles(x86)') ?: 'C:\\Program Files (x86)', (string) getenv('LOCALAPPDATA')];
        foreach (array_filter(array_unique($roots)) as $root) {
            $places[] = $root . '\\Google\\Chrome\\Application\\chrome.exe';
            $places[] = $root . '\\Chromium\\Application\\chrome.exe';
            $places[] = $root . '\\Microsoft\\Edge\\Application\\msedge.exe';
        }

        return $places;
    }

    /**
     * Whether every address of the host of a URL is public: the browser must not be sent to the local network
     *
     * @param  string $url URL
     * @return bool        Public
     */
    public static function isPublicAddress(string $url): bool
    {
        $host = trim((string) parse_url($url, PHP_URL_HOST), '[]');
        if ($host === '') {
            return false;
        }
        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
        if (empty($addresses)) {
            return false;
        }
        foreach ($addresses as $address) {
            if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Open a page on the three screens, take a screenshot of each and measure it
     *
     * @param  string                $url     Address of the page
     * @param  string                $dir     Folder of the screenshots, created if needed
     * @param  array<string, string> $targets Parts of the page to show on a computer: image (address of the heaviest image),
     *                                        copyright (its year)
     * @return array{files: array<string, string>, widths: array<string, int[]>, action_button: array<string, string>, small_text: float|null, copyright_text: string, error: string}
     *         Screenshots by name (desktop, mobile, tablet, footer, image), widths of the page and of the window, action
     *         buttons, share of small text, text of the copyright framed in the footer, errors
     */
    public function capture(string $url, string $dir, array $targets = []): array
    {
        global $langs;

        $result  = ['files' => [], 'widths' => [], 'action_button' => [], 'small_text' => null, 'copyright_text' => '', 'error' => ''];
        $program = self::findProgram();
        if ($program === '') {
            $result['error'] = $langs->transnoentities('AuditCapturesNoBrowser');
            return $result;
        }
        if (!self::isPublicAddress($url)) {
            $result['error'] = $langs->transnoentities('AuditCapturesNotPublic');
            return $result;
        }
        if (dol_mkdir($dir) < 0) {
            $result['error'] = $langs->transnoentities('ErrorCanNotCreateDir', $dir);
            return $result;
        }

        $errors = [];
        try {
            $this->start($program);
            foreach (self::SCREENS as $screen => [$width, $height, $mobile]) {
                try {
                    $this->captureScreen($url, $dir, $screen, $width, $height, $mobile, $targets, $result);
                } catch (Throwable $exception) {
                    $errors[] = $screen . ' : ' . dol_trunc($exception->getMessage(), 120, 'right', 'UTF-8', 1);
                }
            }
        } catch (Throwable $exception) {
            $errors[] = dol_trunc($exception->getMessage(), 200, 'right', 'UTF-8', 1);
        } finally {
            $this->stop();
        }
        $result['error'] = implode(' | ', $errors);

        return $result;
    }

    /**
     * Open the page on one screen, in a context of its own like a new visitor, then take its screenshot and measures
     *
     * @param  string               $url    Address
     * @param  string               $dir    Folder of the screenshots
     * @param  string               $screen desktop, mobile or tablet
     * @param  int                  $width  Width in CSS pixels
     * @param  int                  $height Height in CSS pixels
     * @param  bool                  $mobile  Phone: mobile rendering, user agent of a phone, high density screen
     * @param  array<string, string> $targets Parts of the page to show on a computer (see capture)
     * @param  array<string, mixed>  $result  Result to fill
     * @return void
     */
    private function captureScreen(string $url, string $dir, string $screen, int $width, int $height, bool $mobile, array $targets, array &$result): void
    {
        $context = (string) ($this->call('Target.createBrowserContext')['browserContextId'] ?? '');
        try {
            $target  = (string) ($this->call('Target.createTarget', ['url' => 'about:blank', 'browserContextId' => $context])['targetId'] ?? '');
            $session = (string) ($this->call('Target.attachToTarget', ['targetId' => $target, 'flatten' => true])['sessionId'] ?? '');
            $this->call('Page.enable', [], $session);
            $this->call('Page.setLifecycleEventsEnabled', ['enabled' => true], $session);
            $this->call('Emulation.setDeviceMetricsOverride', [
                'width' => $width, 'height' => $height, 'deviceScaleFactor' => $mobile ? 2 : 1, 'mobile' => $mobile,
                'screenWidth' => $width, 'screenHeight' => $height,
            ], $session);
            if ($mobile) {
                $this->call('Emulation.setUserAgentOverride', ['userAgent' => self::MOBILE_USER_AGENT], $session);
            }

            // « load », then a few seconds for the rest: some sites (Wix...) never stop loading. A page that does not
            // load in time is captured anyway, as it shows
            $this->events = [];
            $loader = '';
            try {
                $loader = (string) ($this->call('Page.navigate', ['url' => $url], $session, self::LOAD_TIMEOUT)['loaderId'] ?? '');
            } catch (RuntimeException $exception) {
                if (strpos($exception->getMessage(), 'timeout') === false) {
                    throw $exception;
                }
            }
            $this->waitLifecycle($session, $loader, 'load', self::LOAD_TIMEOUT);
            $this->waitLifecycle($session, $loader, 'networkIdle', self::IDLE_TIMEOUT);
            usleep(self::SETTLE_DELAY * 1000000);

            $this->shoot($session, $dir, $screen, $result);
            $result['widths'][$screen] = array_map('intval', (array) $this->evaluate('[document.documentElement.scrollWidth, window.innerWidth]', $session));
            if ($screen !== 'tablet') {
                $result['action_button'][$screen] = trim((string) $this->evaluate('(' . self::JS_ACTION_BUTTON . ')()', $session));
            }
            if ($mobile) {
                $result['small_text'] = round((float) $this->evaluate('(' . self::JS_SMALL_TEXT . ')()', $session), 2);
            }

            // On a computer, the parts of the page that prove a finding: its bottom (legal links), its copyright, its
            // heaviest image, each framed in red
            if ($screen === 'desktop') {
                $this->evaluate('window.scrollTo(0, document.documentElement.scrollHeight)', $session);
                usleep(self::SETTLE_DELAY * 1000000);
                $this->shoot($session, $dir, 'footer', $result);
                if (!empty($targets['copyright'])) {
                    $result['copyright_text'] = (string) $this->evaluate('(' . self::JS_COPYRIGHT . ')(' . json_encode((string) $targets['copyright']) . ')', $session);
                    if ($result['copyright_text'] !== '') {
                        usleep(500000);
                        $this->shoot($session, $dir, 'copyright', $result);
                        $this->evaluate('window.doliagencyFramed && (window.doliagencyFramed[1] === null ? window.doliagencyFramed[0].removeAttribute("style") : window.doliagencyFramed[0].setAttribute("style", window.doliagencyFramed[1]))', $session);
                    }
                }
                if (!empty($targets['image']) && $this->evaluate('(' . self::JS_IMAGE . ')(' . json_encode((string) $targets['image'], JSON_UNESCAPED_SLASHES) . ')', $session)) {
                    usleep(self::SETTLE_DELAY * 1000000);
                    $this->shoot($session, $dir, 'image', $result);
                }
            }
        } finally {
            try {
                $this->call('Target.disposeBrowserContext', ['browserContextId' => $context], '', 10);
            } catch (Throwable $exception) {
                // The browser is closed at the end anyway
            }
        }
    }

    /**
     * Screenshot of what the page shows on the screen, saved as <name>.png
     *
     * @param  string               $session Session of the page
     * @param  string               $dir     Folder of the screenshots
     * @param  string               $name    Name of the screenshot
     * @param  array<string, mixed> $result  Result to fill
     * @return void
     */
    private function shoot(string $session, string $dir, string $name, array &$result): void
    {
        $shot = base64_decode((string) ($this->call('Page.captureScreenshot', ['format' => 'png'], $session, 30)['data'] ?? ''));
        if ($shot === '' || file_put_contents($dir . '/' . $name . '.png', $shot) === false) {
            throw new RuntimeException('Screenshot not saved');
        }
        dolChmod($dir . '/' . $name . '.png');
        $result['files'][$name] = $name . '.png';
    }

    /**
     * Run a script in the page
     *
     * @param  string $expression JavaScript expression
     * @param  string $session    Session of the page
     * @return mixed              Value of the expression
     */
    private function evaluate(string $expression, string $session)
    {
        $answer = $this->call('Runtime.evaluate', ['expression' => $expression, 'returnByValue' => true], $session, 20);
        if (!empty($answer['exceptionDetails'])) {
            throw new RuntimeException('Script : ' . ($answer['exceptionDetails']['exception']['description'] ?? $answer['exceptionDetails']['text'] ?? ''));
        }

        return $answer['result']['value'] ?? null;
    }

    /**
     * Wait for a step of the loading of the main frame
     *
     * @param  string $session Session of the page
     * @param  string $loader  Loader of the navigation, empty for any
     * @param  string $name    load, networkIdle...
     * @param  float  $timeout Seconds at most
     * @return bool            Reached in time
     */
    private function waitLifecycle(string $session, string $loader, string $name, float $timeout): bool
    {
        return $this->waitEvent(function (array $event) use ($session, $loader, $name): bool {
            return $event['method'] === 'Page.lifecycleEvent' && ($event['sessionId'] ?? '') === $session
                && ($event['params']['name'] ?? '') === $name && ($loader === '' || ($event['params']['loaderId'] ?? '') === $loader);
        }, $timeout);
    }

    // ---------------------------------------------------------------- browser process

    /**
     * Folder of the profiles of the browser
     *
     * @return string Folder
     */
    private static function tempRoot(): string
    {
        global $conf;

        return !empty($conf->doliagency->dir_temp) ? $conf->doliagency->dir_temp : DOL_DATA_ROOT . '/doliagency/temp';
    }

    /**
     * Remove the profiles left by a browser that was killed (end of the PHP time limit...)
     *
     * @param  string $root Folder of the profiles
     * @return void
     */
    private static function sweepProfiles(string $root): void
    {
        foreach (glob($root . '/' . self::PROFILE_PREFIX . '*', GLOB_ONLYDIR) ?: [] as $folder) {
            if (@filemtime($folder) < time() - self::PROFILE_MAX_AGE) {
                dol_delete_dir_recursive($folder);
            }
        }
    }

    /**
     * Start the browser on a new profile and connect to it
     *
     * @param  string $program Path of the browser
     * @return void
     */
    private function start(string $program): void
    {
        global $langs;

        $root = self::tempRoot();
        dol_mkdir($root);
        self::sweepProfiles($root);
        $this->profile = $root . '/' . self::PROFILE_PREFIX . getmypid() . '-' . bin2hex(random_bytes(4));
        if (dol_mkdir($this->profile) < 0) {
            throw new RuntimeException($langs->transnoentities('ErrorCanNotCreateDir', $this->profile));
        }
        // The browser is stopped and its profile removed even when PHP stops on its time limit
        register_shutdown_function(function () {
            $this->stop();
        });

        $arguments = [
            $program, '--headless=new', '--remote-debugging-port=0', '--user-data-dir=' . $this->profile,
            '--no-first-run', '--no-default-browser-check', '--disable-extensions', '--disable-background-networking',
            '--disable-component-update', '--disable-default-apps', '--disable-sync', '--disable-gpu', '--disable-dev-shm-usage',
            '--hide-scrollbars', '--mute-audio', '--lang=' . str_replace('_', '-', (string) $langs->defaultlang),
            // As Playwright: a site in http stays in http (no switch to https that blocks the page), no translation bar,
            // colors as the site defines them
            '--disable-features=HttpsUpgrades,HttpsFirstBalancedModeAutoEnable,Translate,MediaRouter,OptimizationHints',
            '--force-color-profile=srgb', '--disable-popup-blocking', '--disable-renderer-backgrounding',
            '--disable-background-timer-throttling', '--disable-backgrounding-occluded-windows', '--password-store=basic',
        ];
        // Chrome refuses to start as root without this
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $arguments[] = '--no-sandbox';
        }
        $arguments[] = 'about:blank';

        $null          = DIRECTORY_SEPARATOR === '\\' ? 'NUL' : '/dev/null';
        $this->process = proc_open($arguments, [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']], $pipes);
        if (!is_resource($this->process)) {
            $this->process = null;
            throw new RuntimeException($langs->transnoentities('AuditCapturesStartFailed', basename($program)));
        }

        // The browser writes the port it listens on in its profile
        $portFile = $this->profile . '/DevToolsActivePort';
        $deadline = microtime(true) + self::START_TIMEOUT;
        $lines    = [];
        while (count($lines) < 2) {
            if (microtime(true) > $deadline || !proc_get_status($this->process)['running']) {
                throw new RuntimeException($langs->transnoentities('AuditCapturesStartFailed', basename($program)));
            }
            usleep(100000);
            $lines = is_file($portFile) ? array_values(array_filter(array_map('trim', (array) @file($portFile)))) : [];
        }

        $this->connect((int) $lines[0], $lines[1]);
    }

    /**
     * Close the browser, kill it if it does not answer, and remove its profile
     *
     * @return void
     */
    public function stop(): void
    {
        if (is_resource($this->socket)) {
            try {
                $this->send(['id' => ++$this->lastId, 'method' => 'Browser.close', 'params' => new stdClass()]);
            } catch (Throwable $exception) {
                // Killed below
            }
            fclose($this->socket);
        }
        $this->socket = null;

        if (is_resource($this->process)) {
            $deadline = microtime(true) + 5;
            while (proc_get_status($this->process)['running'] && microtime(true) < $deadline) {
                usleep(100000);
            }
            $status = proc_get_status($this->process);
            if ($status['running']) {
                // Kill the browser and its children: they lock the profile
                if (DIRECTORY_SEPARATOR === '\\') {
                    $taskkill = (getenv('SystemRoot') ?: 'C:\\Windows') . '\\System32\\taskkill.exe';
                    $kill     = proc_open([$taskkill, '/PID', (string) $status['pid'], '/T', '/F'], [0 => ['file', 'NUL', 'r'], 1 => ['file', 'NUL', 'w'], 2 => ['file', 'NUL', 'w']], $pipes);
                    if (is_resource($kill)) {
                        proc_close($kill);
                    }
                }
                proc_terminate($this->process, 9);
            }
            proc_close($this->process);
        }
        $this->process = null;

        if ($this->profile !== '') {
            for ($try = 0; $try < 25 && is_dir($this->profile); $try++) {
                dol_delete_dir_recursive($this->profile);
                if (is_dir($this->profile)) {
                    usleep(200000);
                }
            }
            $this->profile = '';
        }
    }

    // ---------------------------------------------------------------- DevTools protocol

    /**
     * Send a command and wait for its answer, keeping the events received meanwhile
     *
     * @param  string               $method  Method
     * @param  array<string, mixed> $params  Parameters
     * @param  string               $session Session of a page, empty for the browser
     * @param  float                $timeout Seconds at most
     * @return array<string, mixed>          Result
     */
    private function call(string $method, array $params = [], string $session = '', float $timeout = 15): array
    {
        $id      = ++$this->lastId;
        $message = ['id' => $id, 'method' => $method, 'params' => (object) $params];
        if ($session !== '') {
            $message['sessionId'] = $session;
        }
        $this->send($message);

        $deadline = microtime(true) + $timeout;
        while (($answer = $this->receive($deadline)) !== null) {
            if (($answer['id'] ?? null) === $id) {
                if (!empty($answer['error'])) {
                    throw new RuntimeException($method . ' : ' . ($answer['error']['message'] ?? ''));
                }
                return $answer['result'] ?? [];
            }
            $this->keep($answer);
        }

        throw new RuntimeException($method . ' : timeout');
    }

    /**
     * Wait for an event, looking first at the ones already received
     *
     * @param  callable $match   Test of the event
     * @param  float    $timeout Seconds at most
     * @return bool              Received in time
     */
    private function waitEvent(callable $match, float $timeout): bool
    {
        foreach ($this->events as $index => $event) {
            if ($match($event)) {
                unset($this->events[$index]);
                return true;
            }
        }

        $deadline = microtime(true) + $timeout;
        while (($message = $this->receive($deadline)) !== null) {
            if (isset($message['method']) && $match($message)) {
                return true;
            }
            $this->keep($message);
        }

        return false;
    }

    /**
     * Keep an event received while waiting for something else, if it can be waited for later
     *
     * @param  array<string, mixed> $message Message
     * @return void
     */
    private function keep(array $message): void
    {
        if (($message['method'] ?? '') === 'Page.lifecycleEvent') {
            $this->events[] = $message;
        }
    }

    // ---------------------------------------------------------------- WebSocket

    /**
     * Open the WebSocket of the browser
     *
     * @param  int    $port Port
     * @param  string $path Path of the browser endpoint
     * @return void
     */
    private function connect(int $port, string $path): void
    {
        $socket = @stream_socket_client('tcp://127.0.0.1:' . $port, $errorNumber, $errorText, 5);
        if (!is_resource($socket)) {
            throw new RuntimeException('DevTools : ' . $errorText);
        }
        stream_set_timeout($socket, 5);
        $key = base64_encode(random_bytes(16));
        fwrite($socket, 'GET ' . $path . " HTTP/1.1\r\nHost: 127.0.0.1:" . $port . "\r\nUpgrade: websocket\r\nConnection: Upgrade\r\n"
            . 'Sec-WebSocket-Key: ' . $key . "\r\nSec-WebSocket-Version: 13\r\n\r\n");

        $headers = '';
        while (strpos($headers, "\r\n\r\n") === false) {
            $line = fgets($socket);
            if ($line === false) {
                fclose($socket);
                throw new RuntimeException('DevTools : no handshake');
            }
            $headers .= $line;
        }
        if (!preg_match('~^HTTP/1\.1 101~', $headers)) {
            fclose($socket);
            throw new RuntimeException('DevTools : ' . strtok($headers, "\r\n"));
        }

        // Short reads: a wait for an answer checks its deadline every 200 ms
        stream_set_timeout($socket, 0, 200000);
        $this->socket = $socket;
    }

    /**
     * Send a message in a masked text frame, as a client must
     *
     * @param  array<string, mixed> $message Message
     * @return void
     */
    private function send(array $message): void
    {
        $payload = (string) json_encode($message, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $length  = strlen($payload);
        $frame   = chr(0x81);
        if ($length < 126) {
            $frame .= chr(0x80 | $length);
        } elseif ($length < 65536) {
            $frame .= chr(0x80 | 126) . pack('n', $length);
        } else {
            $frame .= chr(0x80 | 127) . pack('J', $length);
        }
        $mask   = random_bytes(4);
        $frame .= $mask . ($payload ^ str_repeat($mask, intdiv($length + 3, 4)));

        for ($written = 0; $written < strlen($frame); $written += $bytes) {
            $bytes = fwrite($this->socket, substr($frame, $written));
            if (empty($bytes)) {
                throw new RuntimeException('DevTools : connection lost');
            }
        }
    }

    /**
     * Receive the next message
     *
     * @param  float                     $deadline Time (microtime) after which nothing is waited for
     * @return array<string, mixed>|null           Message, null when none came in time
     */
    private function receive(float $deadline): ?array
    {
        $message = '';
        while (true) {
            $head = $this->read(2, $message === '' ? $deadline : 0);
            if ($head === null) {
                return null;
            }
            $first  = ord($head[0]);
            $second = ord($head[1]);
            $length = $second & 0x7F;
            if ($length === 126) {
                $length = unpack('n', (string) $this->read(2))[1];
            } elseif ($length === 127) {
                $length = unpack('J', (string) $this->read(8))[1];
            }
            $mask = ($second & 0x80) ? (string) $this->read(4) : '';
            $data = $length > 0 ? (string) $this->read($length) : '';
            if ($mask !== '') {
                $data ^= str_repeat($mask, intdiv($length + 3, 4));
            }

            $opcode = $first & 0x0F;
            if ($opcode === 0x8) {
                throw new RuntimeException('DevTools : connection closed');
            }
            if ($opcode === 0x9) {
                $pong = random_bytes(4);
                fwrite($this->socket, chr(0x8A) . chr(0x80 | strlen($data)) . $pong . ($data ^ str_repeat($pong, intdiv(strlen($data) + 3, 4))));
                continue;
            }
            if ($opcode === 0xA) {
                continue;
            }

            $message .= $data;
            if ($first & 0x80) {
                $decoded = json_decode($message, true);
                return is_array($decoded) ? $decoded : [];
            }
        }
    }

    /**
     * Read bytes of the socket
     *
     * @param  int         $length   Bytes
     * @param  float       $deadline Time after which nothing is waited for (only before the first byte), 0 to wait for a frame already started
     * @return string|null           Bytes, null when nothing came before the deadline
     */
    private function read(int $length, float $deadline = 0): ?string
    {
        $buffer = '';
        $limit  = $deadline > 0 ? $deadline : microtime(true) + 60;
        while (strlen($buffer) < $length) {
            $chunk = @fread($this->socket, $length - strlen($buffer));
            if ($chunk === false || $chunk === '') {
                // A read that times out gives false or nothing: only a closed connection is an error
                if (empty(stream_get_meta_data($this->socket)['timed_out'])) {
                    throw new RuntimeException('DevTools : connection lost');
                }
                if (microtime(true) > $limit) {
                    if ($deadline > 0 && $buffer === '') {
                        return null;
                    }
                    throw new RuntimeException('DevTools : no answer');
                }
                continue;
            }
            $buffer .= $chunk;
            // Once a frame has started, its end is waited for
            $limit = max($limit, microtime(true) + 60);
        }

        return $buffer;
    }
}
