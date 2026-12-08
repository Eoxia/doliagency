<?php

/* Copyright (C) 2026 Eoxia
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
 * \file    class/siteauditpagespeed.class.php
 * \ingroup doliagency
 * \brief   Screenshots of a site taken by Google PageSpeed Insights, for a server without a browser
 */

/**
 * Class SiteAuditPageSpeed
 *
 * PageSpeed Insights runs Lighthouse on the servers of Google and returns, besides its measures, the screenshot of the
 * window and the screenshot of the whole page with the place of its elements. The screenshots of the report are drawn
 * from them: the computer and the phone as the visitor sees them, the bottom of the page, the heaviest image framed in
 * the page. What only a browser driven here measures (width of the page, action buttons, small text, copyright framed)
 * is left out
 */
class SiteAuditPageSpeed
{
    /**
     * @var string Address of the API
     */
    public const API_URL = 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed';

    /**
     * @var int Seconds given to Google for one report: Lighthouse loads the page several times
     */
    private const TIMEOUT = 120;

    /**
     * @var int[] Color of the frame around the heaviest image, as the browser draws it (#ED5958)
     */
    private const FRAME_COLOR = [237, 89, 88];

    /**
     * @var int Width of that frame, in pixels of the screenshot
     */
    private const FRAME_WIDTH = 6;

    /**
     * @var int Quality of the screenshots saved
     */
    private const JPEG_QUALITY = 85;

    /**
     * Key of the API, set in the setup of the module
     *
     * @return string Key, empty when none
     */
    public static function getApiKey(): string
    {
        return trim(getDolGlobalString('DOLIAGENCY_PAGESPEED_API_KEY'));
    }

    /**
     * The screenshots can be asked to Google
     *
     * @return bool True with a key and the libraries needed (cURL, GD)
     */
    public static function isAvailable(): bool
    {
        return self::getApiKey() !== '' && function_exists('curl_multi_init') && function_exists('imagecreatefromstring');
    }

    /**
     * Screenshots of a page on a computer and on a phone, as SiteAuditBrowser::capture() returns them
     *
     * @param  string                $url     Address of the page
     * @param  string                $dir     Folder of the screenshots, created if needed
     * @param  array<string, string> $targets Parts of the page to show: image (address of the heaviest image)
     * @return array{files: array<string, string>, widths: array<string, int[]>, action_button: array<string, string>, small_text: float|null, copyright_text: string, error: string}
     *         Screenshots by name (desktop, mobile, footer, image), errors
     */
    public function capture(string $url, string $dir, array $targets = []): array
    {
        global $langs;

        $result = self::emptyResult();
        if (!self::isAvailable()) {
            $result['error'] = $langs->transnoentities('AuditCapturesNoPageSpeed');
            return $result;
        }
        if (!SiteAuditBrowser::isPublicAddress($url)) {
            $result['error'] = $langs->transnoentities('AuditCapturesNotPublic');
            return $result;
        }

        return $this->captureFromReports($this->fetchReports($url, ['desktop', 'mobile']), $dir, $targets);
    }

    /**
     * Screenshots drawn from the answers of the API
     *
     * @param  array<string, array<string, mixed>|string> $reports Answer of the API by strategy (desktop, mobile), or why it failed
     * @param  string                                     $dir     Folder of the screenshots, created if needed
     * @param  array<string, string>                      $targets Parts of the page to show: image (address of the heaviest image)
     * @return array{files: array<string, string>, widths: array<string, int[]>, action_button: array<string, string>, small_text: float|null, copyright_text: string, error: string}
     */
    public function captureFromReports(array $reports, string $dir, array $targets = []): array
    {
        global $langs;

        $result = self::emptyResult();
        if (dol_mkdir($dir) < 0) {
            $result['error'] = $langs->transnoentities('ErrorCanNotCreateDir', $dir);
            return $result;
        }

        $errors = [];
        foreach ($reports as $strategy => $report) {
            if (!is_array($report)) {
                $errors[] = $strategy . ' : ' . $report;
                continue;
            }
            try {
                $lighthouse = $report['lighthouseResult'] ?? [];
                $page       = self::decodeImage((string) ($lighthouse['fullPageScreenshot']['screenshot']['data'] ?? ''));
                $emulation  = $lighthouse['configSettings']['screenEmulation'] ?? [];
                if ($page !== null && !empty($emulation['width']) && !empty($emulation['height'])) {
                    // The first screen, cut from the whole page: the screenshot of the window is only a small preview
                    $windowHeight = (int) round(imagesx($page) * $emulation['height'] / $emulation['width']);
                    $this->save(self::cut($page, 0, $windowHeight), $dir, $strategy, $result);
                } else {
                    $page   = null;
                    $window = self::decodeImage((string) ($lighthouse['audits']['final-screenshot']['details']['data'] ?? ''));
                    if ($window === null) {
                        throw new RuntimeException($langs->transnoentities('AuditCapturesPageSpeedNoScreenshot'));
                    }
                    $this->save($window, $dir, $strategy, $result);
                }

                // On a computer, the parts of the page that prove a finding, cut from the whole page
                if ($strategy === 'desktop') {
                    if ($page !== null) {
                        $this->save(self::cut($page, imagesy($page) - $windowHeight, $windowHeight), $dir, 'footer', $result);

                        // The places of the elements are in pixels of the screenshot of the whole page
                        $node = self::findImageNode($lighthouse, (string) ($targets['image'] ?? ''));
                        if ($node !== null) {
                            $frame = array_map('intval', array_map('round', $node));
                            // The image in the middle of a window, framed as the browser frames it
                            $top   = $frame['top'] + (int) round(($frame['height'] - $windowHeight) / 2);
                            $shot  = self::cut($page, $top, $windowHeight);
                            $shift = max(0, min($top, imagesy($page) - $windowHeight));
                            self::frame($shot, $frame['left'], $frame['top'] - $shift, $frame['width'], $frame['height']);
                            $this->save($shot, $dir, 'image', $result);
                        }
                    }
                }
            } catch (Throwable $exception) {
                $errors[] = $strategy . ' : ' . dol_trunc($exception->getMessage(), 160, 'right', 'UTF-8', 1);
            }
        }
        $result['error'] = implode(' | ', $errors);

        return $result;
    }

    /**
     * Ask the reports of the strategies to the API, at the same time: each one takes from ten seconds to a minute
     *
     * @param  string                                     $url        Address of the page
     * @param  string[]                                   $strategies desktop, mobile
     * @return array<string, array<string, mixed>|string>             Answer by strategy, or why it failed
     */
    private function fetchReports(string $url, array $strategies): array
    {
        global $dolibarr_main_prod, $langs;

        $multi   = curl_multi_init();
        $handles = [];
        foreach ($strategies as $strategy) {
            $query  = http_build_query(['url' => $url, 'strategy' => $strategy, 'category' => 'performance', 'key' => self::getApiKey()]);
            $handle = curl_init(self::API_URL . '?' . $query);
            // Same rules as getURLContent(): certificate checked in production, proxy of the setup
            curl_setopt_array($handle, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_TIMEOUT        => self::TIMEOUT,
                CURLOPT_SSL_VERIFYPEER => !empty($dolibarr_main_prod) && !getDolGlobalString('MAIN_CURL_DISABLE_VERIFYPEER'),
                CURLOPT_ENCODING       => '',
            ]);
            if (getDolGlobalInt('MAIN_PROXY_USE')) {
                curl_setopt($handle, CURLOPT_PROXY, getDolGlobalString('MAIN_PROXY_HOST') . ':' . getDolGlobalInt('MAIN_PROXY_PORT'));
                if (getDolGlobalString('MAIN_PROXY_USER')) {
                    curl_setopt($handle, CURLOPT_PROXYUSERPWD, getDolGlobalString('MAIN_PROXY_USER') . ':' . getDolGlobalString('MAIN_PROXY_PASS'));
                }
            }
            curl_multi_add_handle($multi, $handle);
            $handles[$strategy] = $handle;
        }

        do {
            $status = curl_multi_exec($multi, $running);
            if ($running) {
                curl_multi_select($multi, 1);
            }
        } while ($running && $status == CURLM_OK);

        $reports = [];
        foreach ($handles as $strategy => $handle) {
            $body   = (string) curl_multi_getcontent($handle);
            $answer = json_decode($body, true);
            if (curl_errno($handle)) {
                $reports[$strategy] = curl_error($handle);
            } elseif (!is_array($answer)) {
                $reports[$strategy] = $langs->transnoentities('AuditCapturesPageSpeedBadAnswer', curl_getinfo($handle, CURLINFO_HTTP_CODE));
            } elseif (!empty($answer['error'])) {
                // Key refused, quota reached, page that Google could not load...
                $reports[$strategy] = 'PageSpeed ' . ($answer['error']['code'] ?? '') . ' : ' . ($answer['error']['message'] ?? '');
            } else {
                $reports[$strategy] = $answer;
            }
            curl_multi_remove_handle($multi, $handle);
            curl_close($handle);
        }
        curl_multi_close($multi);

        return $reports;
    }

    /**
     * Place, in the whole page, of the heaviest image: the element Lighthouse names for that address, else the
     * heaviest image it found
     *
     * @param  array<string, mixed>                                   $lighthouse Report of Lighthouse
     * @param  string                                                 $imageUrl   Address of the heaviest image of the audit
     * @return array{top: float, left: float, width: float, height: float}|null   Place in pixels of the page, null when none
     */
    private static function findImageNode(array $lighthouse, string $imageUrl): ?array
    {
        $nodes = $lighthouse['fullPageScreenshot']['nodes'] ?? [];
        $path  = (string) parse_url($imageUrl, PHP_URL_PATH);
        $file  = basename($path);

        // Images of the page with their element, in the audits about images
        $candidates = [];
        $collect    = function ($items) use (&$collect, &$candidates, $nodes) {
            foreach (is_array($items) ? $items : [] as $item) {
                $id = $item['node']['lhId'] ?? '';
                if (!empty($item['url']) && $id !== '' && !empty($nodes[$id]['width']) && !empty($nodes[$id]['height'])) {
                    $candidates[] = ['url' => (string) $item['url'], 'bytes' => (int) ($item['totalBytes'] ?? 0), 'node' => $nodes[$id]];
                }
                $collect($item['subItems']['items'] ?? []);
            }
        };
        foreach (($lighthouse['audits'] ?? []) as $audit) {
            $collect($audit['details']['items'] ?? []);
        }
        if (empty($candidates)) {
            return null;
        }

        $chosen = null;
        if ($path !== '') {
            foreach ($candidates as $candidate) {
                $candidatePath = (string) parse_url($candidate['url'], PHP_URL_PATH);
                if ($candidatePath === $path || (strlen($file) > 4 && basename($candidatePath) === $file)) {
                    $chosen = $candidate;
                    break;
                }
            }
        }
        if ($chosen === null) {
            usort($candidates, function ($first, $second) {
                return $second['bytes'] <=> $first['bytes'];
            });
            $chosen = $candidates[0]['bytes'] > 0 ? $candidates[0] : null;
        }
        if ($chosen === null) {
            return null;
        }

        return [
            'top'    => (float) $chosen['node']['top'],
            'left'   => (float) $chosen['node']['left'],
            'width'  => (float) $chosen['node']['width'],
            'height' => (float) $chosen['node']['height'],
        ];
    }

    /**
     * Image of a data URL (data:image/jpeg;base64,...), JPEG or WebP
     *
     * @param  string        $dataUrl Data URL
     * @return GdImage|null          Image, null when there is none
     */
    private static function decodeImage(string $dataUrl)
    {
        if (!preg_match('~^data:image/[a-z]+;base64,(.+)$~s', $dataUrl, $matches)) {
            return null;
        }
        $image = @imagecreatefromstring((string) base64_decode($matches[1]));

        return $image === false ? null : $image;
    }

    /**
     * Band of the whole width of an image, kept inside it
     *
     * @param  GdImage $image  Image
     * @param  int     $top    Top of the band, moved up or down to stay in the image
     * @param  int     $height Height of the band, no more than the image
     * @return GdImage         Band
     */
    private static function cut($image, int $top, int $height)
    {
        $height = max(1, min($height, imagesy($image)));
        $top    = max(0, min($top, imagesy($image) - $height));
        $band   = imagecreatetruecolor(imagesx($image), $height);
        imagecopy($band, $image, 0, 0, 0, $top, imagesx($image), $height);

        return $band;
    }

    /**
     * Red frame drawn inside a part of an image
     *
     * @param  GdImage $image  Image
     * @param  int     $left   Left of the part
     * @param  int     $top    Top of the part
     * @param  int     $width  Width of the part
     * @param  int     $height Height of the part
     * @return void
     */
    private static function frame($image, int $left, int $top, int $width, int $height): void
    {
        $color = imagecolorallocate($image, self::FRAME_COLOR[0], self::FRAME_COLOR[1], self::FRAME_COLOR[2]);
        for ($line = 0; $line < self::FRAME_WIDTH; $line++) {
            imagerectangle($image, $left + $line, $top + $line, $left + $width - 1 - $line, $top + $height - 1 - $line, $color);
        }
    }

    /**
     * Save a screenshot as <name>.jpg (the PDF does not read WebP)
     *
     * @param  GdImage              $image  Image
     * @param  string               $dir    Folder of the screenshots
     * @param  string               $name   Name of the screenshot
     * @param  array<string, mixed> $result Result to fill
     * @return void
     */
    private function save($image, string $dir, string $name, array &$result): void
    {
        $file = $name . '.jpg';
        if (!imagejpeg($image, $dir . '/' . $file, self::JPEG_QUALITY)) {
            throw new RuntimeException('Screenshot not saved');
        }
        dolChmod($dir . '/' . $file);
        $result['files'][$name] = $file;
    }

    /**
     * Result without any screenshot
     *
     * @return array{files: array<string, string>, widths: array<string, int[]>, action_button: array<string, string>, small_text: float|null, copyright_text: string, error: string}
     */
    private static function emptyResult(): array
    {
        return ['files' => [], 'widths' => [], 'action_button' => [], 'small_text' => null, 'copyright_text' => '', 'error' => ''];
    }
}
