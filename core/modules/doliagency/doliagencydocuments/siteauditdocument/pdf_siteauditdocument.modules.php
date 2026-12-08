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
 * \file    core/modules/doliagency/doliagencydocuments/siteauditdocument/pdf_siteauditdocument.modules.php
 * \ingroup doliagency
 * \brief   Report of a site audit for the prospect: a landscape 16:9 slideshow, as a native PDF
 */

// Load Saturne libraries
dol_include_once('/saturne/core/modules/saturne/modules_saturne.php');

// Load DoliAgency libraries
dol_include_once('/doliagency/class/siteaudit.class.php');
dol_include_once('/doliagency/lib/doliagency_siteaudit.lib.php');
require_once __DIR__ . '/mod_siteauditdocument_standard.php';

/**
 * Report of a site audit: cover, summary, one slide per domain to fix, action plan and offers.
 * The slides of the former audit tool (HTML printed by a browser) drawn with TCPDF: the sizes of its style sheet are
 * kept in CSS pixels (a slide is 1280 × 720 px) and converted, its fonts (Archivo, Nunito) and icons are embedded
 */
class pdf_siteauditdocument extends SaturneDocumentModel
{
    /**
     * @var string Module
     */
    public string $module = 'doliagency';

    /**
     * @var string Document type
     */
    public string $document_type = 'siteauditdocument';

    /**
     * @var float Width of a slide in mm (1280 px)
     */
    private const W = 338.67;

    /**
     * @var float Height of a slide in mm (720 px)
     */
    private const H = 190.5;

    /**
     * @var float Millimeters in a CSS pixel of a slide
     */
    private const PX = 0.264586;

    /**
     * @var float Margin of a slide in mm (64 px)
     */
    private const P = 16.93;

    /**
     * @var string Rounded corners for TCPDF, which lists them from the top right corner clockwise
     */
    private const CORNERS_ALL    = '1111';
    private const CORNERS_TOP    = '1001';
    private const CORNERS_BOTTOM = '0110';
    private const CORNERS_RIGHT  = '1100';

    /**
     * @var array<string, int[]> Colors of the report
     */
    private const C = [
        'navy'    => [15, 7, 103],
        'navy2'   => [26, 16, 128],
        'border2' => [44, 35, 150],
        'mint'    => [189, 241, 230],
        'yellow'  => [255, 204, 106],
        'violet'  => [111, 98, 255],
        'indigo'  => [75, 63, 214],
        'red'     => [237, 89, 88],
        'grey'    => [242, 245, 247],
        'back'    => [247, 249, 252],
        'back2'   => [238, 242, 246],
        'text'    => [55, 57, 59],
        'soft'    => [127, 143, 170],
        'border'  => [227, 231, 238],
        'light'   => [220, 218, 245],
        'footer'  => [169, 164, 224],
        'white'   => [255, 255, 255],
        'black'   => [0, 0, 0],
    ];

    /**
     * @var array<string, array{0: string, 1: string, 2: string}> Fonts of the report by style: TCPDF family, TCPDF style,
     *      file in the fonts folder of the module. title = Archivo 700, heavy = Archivo 800, then Nunito 400, 700 (B),
     *      600 (semi) and 800 (X)
     */
    private const FONTS = [
        'title' => ['doliagencyarchivo', '', 'archivo700'],
        'heavy' => ['doliagencyarchivo', 'B', 'archivo800'],
        ''      => ['doliagencynunito', '', 'nunito400'],
        'B'     => ['doliagencynunito', 'B', 'nunito700'],
        'semi'  => ['doliagencynunitosemi', '', 'nunito600'],
        'X'     => ['doliagencynunitox', '', 'nunito800'],
    ];

    /**
     * @var array<string, string> Icons of the report (24 × 24, drawn with a 2 px stroke)
     */
    private const ICONS = [
        'lock'  => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'check' => '<path d="M5 12l5 5 9-10"/>',
        'alert' => '<path d="M12 3l10 18H2z"/><path d="M12 10v4M12 17.5v.5"/>',
        'info'  => '<circle cx="12" cy="12" r="9"/><path d="M12 11v6M12 7.5v.5"/>',
        'tel'   => '<path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7c.1.9.4 1.8.7 2.7a2 2 0 0 1-.5 2.1L8 9.8a16 16 0 0 0 6 6l1.3-1.3a2 2 0 0 1 2.1-.4c.9.3 1.8.6 2.7.7a2 2 0 0 1 1.7 2z"/>',
        'mail'  => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
    ];

    /**
     * @var string Font used when the fonts of the report cannot be (language without Latin letters...)
     */
    private string $font = 'helvetica';

    /**
     * @var bool Fonts of the report embedded
     */
    private bool $brandFonts = false;

    /**
     * @var bool Shadows drawn (not in PDF/A, which has no transparency)
     */
    private bool $shadows = true;

    /**
     * @var int Number of the slide being drawn
     */
    private int $slideNumber = 0;

    /**
     * Constructor
     *
     * @param DoliDB $db Database handler
     */
    public function __construct(DoliDB $db)
    {
        global $langs;

        parent::__construct($db, $this->module, $this->document_type);

        $this->name        = $langs->transnoentities('SiteAuditReport');
        $this->description = $langs->transnoentities('SiteAuditReportDescription');
        $this->type        = 'pdf';
        $this->version     = '1.1.0';
    }

    /**
     * Return description of a module
     *
     * @param  Translate $langs Lang object to use for output
     * @return string           Description
     */
    public function info(Translate $langs): string
    {
        return $this->description;
    }

    // ---------------------------------------------------------------- content

    /**
     * Findings of some categories that need work, the critical ones first
     *
     * @param  array<int, array<string, mixed>> $findings   Findings
     * @param  string[]                         $categories Categories
     * @return array<int, array<string, mixed>>             Findings with their texts
     */
    private function points(array $findings, array $categories): array
    {
        $points = [];
        foreach ($findings as $finding) {
            if (in_array($finding['cat'], $categories) && in_array($finding['level'], [SiteAuditor::CRIT, SiteAuditor::WARN])) {
                $points[] = array_merge($finding, doliagency_siteaudit_finding_texts($finding));
            }
        }
        usort($points, function ($first, $second) {
            return ($first['level'] == SiteAuditor::CRIT ? 0 : 1) <=> ($second['level'] == SiteAuditor::CRIT ? 0 : 1);
        });

        return $points;
    }

    /**
     * At most a number of points, the last place saying how many are left
     *
     * @param  array<int, array<string, mixed>> $points Points
     * @param  int                              $max    Places
     * @return array<int, array<string, mixed>>         Points
     */
    private function limit(array $points, int $max): array
    {
        global $langs;

        if (count($points) <= $max) {
            return $points;
        }
        $left   = count($points) - ($max - 1);
        $points = array_slice($points, 0, $max - 1);

        $points[] = ['level' => SiteAuditor::INFO, 'title' => $langs->transnoentities('AuditReportMorePoints', $left), 'detail' => '', 'solution' => ''];

        return $points;
    }

    /**
     * The solutions of some points, without repeating one
     *
     * @param  array<int, array<string, mixed>> $points Points
     * @return string                                   Solutions, joined
     */
    private function solution(array $points): string
    {
        $solutions = [];
        foreach ($points as $point) {
            $solution = rtrim((string) ($point['solution'] ?? ''), '.');
            if ($solution !== '' && !in_array($solution, $solutions)) {
                $solutions[] = $solution;
            }
        }

        return empty($solutions) ? '' : implode(' ; ', array_slice($solutions, 0, 3)) . '.';
    }

    /**
     * Weight of the images of the home page, written out (580 Ko, 2,4 Mo)
     *
     * @param  int    $weight Bytes
     * @return string         Weight, empty when unknown
     */
    private function weight(int $weight): string
    {
        global $langs;

        if ($weight <= 0) {
            return '';
        }

        return $weight >= 1048576 ? price(round($weight / 1048576, 1), 0, $langs, 0, 1, 1) . ' ' . $langs->transnoentities('Mb') : round($weight / 1024) . ' ' . $langs->transnoentities('Kb');
    }

    /**
     * Slides of the domains to fix, in the order of the report. A slide shows a screenshot of the site when there is
     * one, else its points become cards with their solution
     *
     * @param  SiteAudit             $object   Site audit
     * @param  array<string, mixed>  $result   Result of the audit
     * @param  string                $date     Long date of the audit
     * @param  array<string, string> $captures Screenshots of the site by screen
     * @return array<int, array<string, mixed>> Slides
     */
    private function domainSlides(SiteAudit $object, array $result, string $date, array $captures): array
    {
        global $langs;

        $findings    = $result['findings'] ?? [];
        $slides      = [];
        $httpsKo     = ($result['https'] ?? '') !== 'ok';
        $noteCapture = $langs->transnoentities('AuditReportNoteCapture', $date);

        // HTTPS and security together, as in the model
        $points = $this->points($findings, ['https', 'securite']);
        if (!empty($points)) {
            $hasSecurity = !empty(array_filter($points, function ($point) {
                return $point['cat'] == 'securite';
            }));
            $title    = $httpsKo ? ($hasSecurity ? 'AuditReportHttpsAndServer' : 'AuditReportNoHttps') : 'AuditReportProtect';
            $slides[] = ['type' => 'bar', 'eyebrow' => 'AuditReportEyebrowSecurity', 'title' => $langs->transnoentities($title), 'points' => $this->limit($points, 6), 'httpsKo' => $httpsKo, 'note' => $langs->transnoentities('AuditReportNoteBar')];
        }

        // Phone and tablet
        $points = $this->points($findings, ['mobile']);
        if (!empty($points)) {
            $phoneWidths = $result['mobile_width'] ?? [];
            $phoneKo     = empty($result['viewport']) || (!empty($phoneWidths) && max($phoneWidths) > SiteAuditBrowser::SCREENS['mobile'][0] + 20);
            $tabletKo    = in_array('MobileTabletOverflow', array_column($points, 'code'));
            if ($phoneKo) {
                $title  = $langs->transnoentities(empty($result['viewport']) ? 'AuditReportPhoneUnreadable' : 'AuditReportPhoneTooWide');
                $visual = 'mobile';
            } elseif ($tabletKo) {
                $title  = $langs->transnoentities('AuditReportTabletCut');
                $visual = 'tablet';
            } else {
                $title  = $points[0]['title'];
                $visual = 'mobile';
            }
            [$width, $height] = SiteAuditBrowser::SCREENS[$visual];
            $note     = $phoneKo || $tabletKo ? $langs->transnoentities('AuditReportNoteCaptureScreen', $date, $width, $height) : $noteCapture;
            $points[] = ['level' => $phoneKo ? SiteAuditor::CRIT : SiteAuditor::WARN, 'title' => $langs->transnoentities($phoneKo ? 'AuditReportMobileFirst' : 'AuditReportSmallScreens'), 'detail' => '', 'solution' => ''];
            $slides[] = ['type' => 'image', 'visual' => $visual, 'eyebrow' => $visual == 'tablet' ? 'AuditReportEyebrowTablet' : 'AuditReportEyebrowPhone', 'title' => $title, 'points' => $this->limit($points, 4), 'note' => $note];
        }

        // Design and experience of the visitor
        $points = $this->points($findings, ['ux']);
        if (!empty($points)) {
            $codes    = array_column($points, 'code');
            $title    = in_array('UxNoActionButton', $codes) ? 'AuditReportNoAction' : (in_array('UxEmptyPages', $codes) ? 'AuditReportEmptyPages' : 'AuditReportHardToContact');
            $slides[] = ['type' => 'image', 'visual' => 'desktop', 'caption' => $langs->transnoentities('AuditReportCaptionFirstScreen'), 'eyebrow' => 'AuditCategoryUx', 'title' => $langs->transnoentities($title), 'points' => $this->limit($points, 4), 'note' => $noteCapture];
        }

        // Age and design: the copyright framed at the bottom of the page, or the page as it still looks; nothing shows
        // outdated code, so those points go without a screenshot
        $points = $this->points($findings, ['age']);
        if (!empty($points)) {
            $codes  = array_column($points, 'code');
            $frozen = $points[0]['code'] == 'AgeNotModified' && $points[0]['level'] == SiteAuditor::CRIT && !empty($result['last_modified']);
            if (in_array('AgeOldCopyright', $codes) && !empty($result['copyright_text'])) {
                [$visual, $caption] = ['copyright', $langs->transnoentities('AuditReportCaptionCopyright', $result['copyright_text'])];
            } elseif ($frozen) {
                [$visual, $caption] = ['desktop', $langs->transnoentities('AuditReportCaptionToday')];
            } else {
                [$visual, $caption] = ['', ''];
            }
            $slides[] = ['type' => 'image', 'visual' => $visual, 'caption' => $caption, 'eyebrow' => 'AuditReportEyebrowAge', 'title' => $frozen ? $langs->transnoentities('AuditReportFrozen', $result['last_modified']) : $points[0]['title'], 'points' => $this->limit($points, 4), 'note' => $noteCapture];
        }

        // Speed: the weight of the images in big, beside the heaviest image framed in the page
        $points = $this->points($findings, ['perf']);
        if (!empty($points)) {
            $weight   = $this->weight((int) ($result['images_weight'] ?? 0));
            $heaviest = $this->weight((int) ($result['heaviest_image']['size'] ?? 0));
            $points   = $this->limit($points, 3);
            $points[] = ['level' => SiteAuditor::WARN, 'title' => $langs->transnoentities('AuditReportImagesTarget'), 'detail' => '', 'solution' => ''];
            $slides[] = [
                'type' => 'image', 'visual' => 'image', 'caption' => $langs->transnoentities('AuditReportCaptionHeavyImage', $heaviest),
                'eyebrow' => 'AuditCategoryPerf', 'figure' => $weight,
                'title' => $weight !== '' ? $langs->transnoentities('AuditReportImagesOnHome') : $points[0]['title'],
                'titleWithoutFigure' => $weight !== '' ? $langs->transnoentities('AuditReportImagesWeight', $weight) : $points[0]['title'],
                'points' => $points, 'note' => $langs->transnoentities('AuditReportNoteWeights', $date),
            ];
        }

        // SEO: always cards
        $points = $this->points($findings, ['seo']);
        if (!empty($points)) {
            $critical = in_array(SiteAuditor::CRIT, array_column($points, 'level'));
            $cards    = $this->limit($points, 6);
            // Completed with what is right: the prospect sees that everything was checked
            foreach ($findings as $finding) {
                if (count($cards) >= 6) {
                    break;
                }
                if ($finding['cat'] == 'seo' && $finding['level'] == SiteAuditor::OK) {
                    $cards[] = array_merge($finding, doliagency_siteaudit_finding_texts($finding));
                }
            }
            $slides[] = ['type' => 'cards', 'eyebrow' => 'AuditCategorySeo', 'title' => $langs->transnoentities($critical ? 'AuditReportSeoBad' : 'AuditReportSeoBetter'), 'points' => $cards, 'solution' => $this->solution($points), 'note' => $langs->transnoentities('AuditReportNoteDate', $date)];
        }

        // Legal and cookies
        $points = $this->points($findings, ['legal']);
        if (!empty($points)) {
            $critical = in_array(SiteAuditor::CRIT, array_column($points, 'level'));
            $caption  = $langs->transnoentities(in_array('LegalNoNotice', array_column($points, 'code')) ? 'AuditReportCaptionFooterNoNotice' : 'AuditReportCaptionFooter');
            $slides[] = ['type' => 'image', 'visual' => 'footer', 'caption' => $caption, 'eyebrow' => 'AuditCategoryLegal', 'title' => $langs->transnoentities($critical ? 'AuditReportLegalBad' : 'AuditReportLegalBetter'), 'points' => $this->limit($points, 4), 'note' => $langs->transnoentities('AuditReportNoteLegal')];
        }

        foreach ($slides as $index => $slide) {
            $slides[$index]['eyebrow'] = ($index + 1) . ' · ' . $langs->transnoentities($slide['eyebrow']);
            // Without its screenshot, a slide shows its points as cards with their solution
            if ($slide['type'] == 'image' && empty($captures[$slide['visual']])) {
                $slides[$index]['type']     = 'cards';
                $slides[$index]['title']    = $slide['titleWithoutFigure'] ?? $slide['title'];
                $slides[$index]['figure']   = '';
                $slides[$index]['solution'] = $this->solution($slide['points']);
                if ($slide['note'] === $noteCapture || strpos($slide['note'], $noteCapture) === 0) {
                    $slides[$index]['note'] = $langs->transnoentities('AuditReportNoteDate', $date);
                }
            }
        }

        return $slides;
    }

    /**
     * Steps of the action plan: urgent fixes, quick fixes, then the new site
     *
     * @param  array<string, mixed>             $result Result of the audit
     * @return array<int, array<string, mixed>>         Steps
     */
    private function plan(array $result): array
    {
        global $langs;

        // Solutions of the findings of a level, without repeating one
        $actions = function (string $level) use ($result): array {
            $out = [];
            foreach ($result['findings'] ?? [] as $finding) {
                if ($finding['level'] != $level) {
                    continue;
                }
                $texts  = doliagency_siteaudit_finding_texts($finding);
                $action = rtrim($texts['solution'] !== '' ? $texts['solution'] : $texts['title'], '.');
                if (!in_array($action, $out)) {
                    $out[] = $action;
                }
            }
            return array_slice($out, 0, 5);
        };

        $steps = [
            ['label' => $langs->transnoentities('AuditReportStepUrgent'), 'level' => SiteAuditor::CRIT, 'title' => $langs->transnoentities('AuditReportStepUrgentTitle'), 'actions' => $actions(SiteAuditor::CRIT)],
            ['label' => $langs->transnoentities('AuditReportStepSoon'), 'level' => SiteAuditor::WARN, 'title' => $langs->transnoentities('AuditReportStepSoonTitle'), 'actions' => $actions(SiteAuditor::WARN)],
            ['label' => $langs->transnoentities('AuditReportStepNew'), 'level' => SiteAuditor::OK, 'title' => $langs->transnoentities('AuditReportStepNewTitle'), 'actions' => explode('|', $langs->transnoentities('AuditReportNewSiteActions'))],
        ];

        return array_values(array_filter($steps, function ($step) {
            return !empty($step['actions']);
        }));
    }

    // ---------------------------------------------------------------- drawing

    /**
     * Millimeters of CSS pixels of a slide
     *
     * @param  float $pixels Pixels
     * @return float         Millimeters
     */
    private static function px(float $pixels): float
    {
        return $pixels * self::PX;
    }

    /**
     * Font of a style of the report
     *
     * @param  TCPDF  $pdf   PDF
     * @param  string $style title, heavy, '' (regular), semi, B, X, followed by D to strike the text through
     * @param  float  $size  Size in pt
     * @return void
     */
    private function setFont($pdf, string $style, float $size): void
    {
        $strike = $style !== '' && substr($style, -1) === 'D';
        $base   = $strike ? substr($style, 0, -1) : $style;
        if ($this->brandFonts) {
            [$family, $fontStyle] = self::FONTS[$base] ?? self::FONTS[''];
        } else {
            $family    = $this->font;
            $fontStyle = in_array($base, ['', 'semi']) ? '' : 'B';
        }
        $pdf->SetFont($family, $fontStyle . ($strike ? 'D' : ''), $size);
    }

    /**
     * Set a color for the fill, the text or the lines
     *
     * @param  TCPDF  $pdf   PDF
     * @param  string $what  fill, text or draw
     * @param  int[]  $color RGB
     * @return void
     */
    private function color($pdf, string $what, array $color): void
    {
        if ($what == 'fill') {
            $pdf->SetFillColor($color[0], $color[1], $color[2]);
        } elseif ($what == 'text') {
            $pdf->SetTextColor($color[0], $color[1], $color[2]);
        } else {
            $pdf->SetDrawColor($color[0], $color[1], $color[2]);
        }
    }

    /**
     * French typography: the colon and its friends never start a line
     *
     * @param  string $text Text
     * @return string       Text with non-breaking spaces
     */
    private function typography(string $text): string
    {
        return (string) preg_replace(['~ ([:;!?»])~u', '~« ~u'], ["\u{00A0}$1", "«\u{00A0}"], $text);
    }

    /**
     * Text in a box, cut with … when it would take more lines than allowed
     *
     * @param  TCPDF  $pdf      PDF
     * @param  float  $x        Left
     * @param  float  $y        Top
     * @param  float  $w        Width
     * @param  string $text     Text
     * @param  float  $size     Font size (pt)
     * @param  string $style    Style (see setFont)
     * @param  int[]  $color    Color
     * @param  int    $maxLines Lines at most, 0 for no limit
     * @param  string $align    Alignment
     * @param  float  $leading  Height of a line, as a factor of the font size
     * @return float            Bottom of the text
     */
    private function text($pdf, float $x, float $y, float $w, string $text, float $size, string $style, array $color, int $maxLines = 0, string $align = 'L', float $leading = 1.25): float
    {
        $this->setFont($pdf, $style, $size);
        $this->color($pdf, 'text', $color);
        $text = $this->typography($text);
        if ($maxLines > 0 && $pdf->getNumLines($text, $w) > $maxLines) {
            $words = explode(' ', $text);
            while (count($words) > 1 && $pdf->getNumLines(implode(' ', $words) . '…', $w) > $maxLines) {
                array_pop($words);
            }
            $text = rtrim(implode(' ', $words), ' ,;:') . '…';
        }
        $lineHeight = $size * 0.3528 * $leading;
        $pdf->MultiCell($w, $lineHeight, $text, 0, $align, false, 1, $x, $y, true, 0, false, false, 0, 'T', false);

        return $pdf->GetY();
    }

    /**
     * Width of a text on one line
     *
     * @param  TCPDF  $pdf   PDF
     * @param  string $text  Text
     * @param  float  $size  Font size (pt)
     * @param  string $style Style
     * @return float         Width
     */
    private function textWidth($pdf, string $text, float $size, string $style): float
    {
        $this->setFont($pdf, $style, $size);

        return $pdf->GetStringWidth($this->typography($text));
    }

    /**
     * Height of what a drawing would take, without drawing it
     *
     * @param  TCPDF    $pdf  PDF
     * @param  callable $draw Drawing from a top, returning its bottom
     * @return float          Height
     */
    private function measure($pdf, callable $draw): float
    {
        $pdf->startTransaction();
        $bottom = $draw(0.0);
        $pdf->rollbackTransaction(true);

        return $bottom;
    }

    /**
     * New slide with its background
     *
     * @param  TCPDF $pdf        PDF
     * @param  int[] $background Color
     * @return void
     */
    private function slide($pdf, array $background): void
    {
        $pdf->AddPage();
        $this->slideNumber++;
        $this->color($pdf, 'fill', $background);
        $pdf->Rect(0, 0, self::W, self::H, 'F');
    }

    /**
     * Small title above the title of a slide, in capitals
     *
     * @param  TCPDF  $pdf  PDF
     * @param  string $text Text
     * @param  float  $x    Left
     * @param  float  $y    Top
     * @param  float  $w    Width
     * @param  bool   $dark Dark slide
     * @return float        Bottom, with its margin
     */
    private function eyebrow($pdf, string $text, float $x, float $y, float $w, bool $dark = false): float
    {
        $pdf->setFontSpacing(self::px(2.4));
        $bottom = $this->text($pdf, $x, $y, $w, mb_strtoupper($text), 10.5, 'heavy', $dark ? self::C['mint'] : self::C['indigo'], 2, 'L', 1.2);
        $pdf->setFontSpacing(0);

        return $bottom + self::px(14);
    }

    /**
     * Title of a slide
     *
     * @param  TCPDF  $pdf  PDF
     * @param  string $text Text
     * @param  float  $x    Left
     * @param  float  $y    Top
     * @param  float  $w    Width
     * @param  float  $size Font size in CSS pixels
     * @param  bool   $dark Dark slide
     * @return float        Bottom, with its margin
     */
    private function title($pdf, string $text, float $x, float $y, float $w, float $size = 40, bool $dark = false): float
    {
        return $this->text($pdf, $x, $y, $w, $text, $size * 0.75, 'title', $dark ? self::C['white'] : self::C['navy'], 3, 'L', 1.12) + self::px(26);
    }

    /**
     * Footer of a slide: what it is about on the left, its number on the right
     *
     * @param  TCPDF  $pdf   PDF
     * @param  string $left  Left text
     * @param  string $right Right text, the number of the slide by default
     * @param  bool   $dark  Dark slide
     * @return void
     */
    private function footer($pdf, string $left, string $right = '', bool $dark = false): void
    {
        $color = $dark ? self::C['footer'] : self::C['soft'];
        $y     = self::px(670);
        $this->text($pdf, self::P, $y, 240, $left, 9.75, '', $color, 1, 'L', 1.55);
        $this->text($pdf, self::W - self::P - 80, $y, 80, $right !== '' ? $right : (string) $this->slideNumber, 9.75, '', $color, 1, 'R', 1.55);
    }

    /**
     * Rounded label of a level (Critical, To improve, Compliant, To note)
     *
     * @param  TCPDF  $pdf    PDF
     * @param  float  $x      Left
     * @param  float  $y      Top
     * @param  string $level  crit, warn, ok or info
     * @param  string $text   Text, the name of the level by default
     * @param  float  $size   Font size in CSS pixels
     * @param  float  $radius Radius of the corners in CSS pixels, round by default
     * @return float          Width
     */
    private function pill($pdf, float $x, float $y, string $level, string $text = '', float $size = 13, float $radius = 0): float
    {
        global $langs;

        $styles = [
            SiteAuditor::CRIT => [self::C['red'], self::C['white'], 'AuditLevelCrit'],
            SiteAuditor::WARN => [self::C['yellow'], self::C['navy'], 'AuditLevelWarn'],
            SiteAuditor::OK   => [self::C['mint'], self::C['navy'], 'AuditReportCompliant'],
            SiteAuditor::INFO => [[230, 233, 239], self::C['soft'], 'AuditReportToNote'],
        ];
        [$background, $color, $key] = $styles[$level] ?? $styles[SiteAuditor::INFO];
        $text = $text !== '' ? $text : $langs->transnoentities($key);

        $padding = $size >= 13 ? 12 : 10;
        $w       = $this->textWidth($pdf, $text, $size * 0.75, 'heavy') + self::px(2 * $padding);
        $h       = self::px($size * 1.2 + ($size >= 13 ? 8 : 6));
        $this->color($pdf, 'fill', $background);
        $pdf->RoundedRect($x, $y, $w, $h, $radius > 0 ? self::px($radius) : $h / 2, self::CORNERS_ALL, 'F');
        $this->text($pdf, $x, $y + ($h - $size * 0.75 * 0.3528 * 1.2) / 2, $w, $text, $size * 0.75, 'heavy', $color, 1, 'C', 1.2);

        return $w;
    }

    /**
     * Color of the bar or of the circle of a level
     *
     * @param  string $level Level
     * @return int[]         RGB
     */
    private function levelColor(string $level): array
    {
        return [SiteAuditor::CRIT => self::C['red'], SiteAuditor::WARN => self::C['yellow'], SiteAuditor::OK => self::C['mint']][$level] ?? [201, 207, 219];
    }

    /**
     * Icon of the report
     *
     * @param  TCPDF  $pdf   PDF
     * @param  string $name  Name (see ICONS)
     * @param  float  $x     Left
     * @param  float  $y     Top
     * @param  float  $size  Size in CSS pixels
     * @param  int[]  $color Color
     * @return void
     */
    private function icon($pdf, string $name, float $x, float $y, float $size, array $color): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"><g fill="none" stroke="'
            . sprintf('#%02X%02X%02X', $color[0], $color[1], $color[2]) . '" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">'
            . self::ICONS[$name] . '</g></svg>';
        $pdf->ImageSVG('@' . $svg, $x, $y, self::px($size), self::px($size));
    }

    /**
     * Blurred shadow under a box, as a CSS box-shadow: layers of a light transparent color
     *
     * @param  TCPDF $pdf     PDF
     * @param  float $x       Left of the box
     * @param  float $y       Top of the box
     * @param  float $w       Width of the box
     * @param  float $h       Height of the box
     * @param  float $radius  Radius of the box
     * @param  float $offset  Vertical offset in CSS pixels
     * @param  float $blur    Blur in CSS pixels
     * @param  int[] $color   Color
     * @param  float $opacity Opacity
     * @return void
     */
    private function shadow($pdf, float $x, float $y, float $w, float $h, float $radius, float $offset, float $blur, array $color, float $opacity): void
    {
        if (!$this->shadows) {
            return;
        }
        $steps = 20;
        $this->color($pdf, 'fill', $color);
        $pdf->setAlpha(1, 'Normal', $opacity / $steps * 2.2);
        for ($step = 0; $step < $steps; $step++) {
            $spread = self::px($blur * ($step + 0.5) / $steps - $blur / 2);
            $pdf->RoundedRect($x - $spread, $y + self::px($offset) - $spread, $w + 2 * $spread, $h + 2 * $spread, max(0.1, $radius + $spread), self::CORNERS_ALL, 'F');
        }
        $pdf->setAlpha(1);
    }

    /**
     * Screenshot filling a box from its top, cut at the edges, as object-fit: cover; object-position: top
     *
     * @param  TCPDF  $pdf     PDF
     * @param  string $file    Screenshot, PNG (browser) or JPEG (PageSpeed): the type follows the extension
     * @param  float  $x       Left
     * @param  float  $y       Top
     * @param  float  $w       Width
     * @param  float  $h       Height
     * @param  float  $radius  Radius of the corners
     * @param  string $corners Rounded corners
     * @return void
     */
    private function screenshot($pdf, string $file, float $x, float $y, float $w, float $h, float $radius, string $corners = self::CORNERS_ALL): void
    {
        $size = @getimagesize($file);
        if (empty($size[0]) || empty($size[1])) {
            return;
        }
        $scale = max($w / $size[0], $h / $size[1]);
        $drawW = $size[0] * $scale;
        $drawH = $size[1] * $scale;

        $pdf->StartTransform();
        $pdf->RoundedRect($x, $y, $w, $h, $radius, $corners, 'CNZ');
        $pdf->Image($file, $x + ($w - $drawW) / 2, $y, $drawW, $drawH, '', '', '', false, 300, '', false, false, 0, false, false, false);
        $pdf->StopTransform();
    }

    /**
     * Points with a colored bar on their left, in one or two columns, row by row
     *
     * @param  TCPDF                            $pdf     PDF
     * @param  array<int, array<string, mixed>> $points  Points
     * @param  float                            $x       Left
     * @param  float                            $y       Top
     * @param  float                            $w       Width
     * @param  int                              $columns Columns
     * @return float                                     Bottom
     */
    private function bullets($pdf, array $points, float $x, float $y, float $w, int $columns = 1): float
    {
        $gap     = self::px(44);
        $columnW = ($w - ($columns - 1) * $gap) / $columns;
        $top     = $y;
        $bottom  = $y;
        foreach (array_chunk(array_values($points), $columns) as $row) {
            $rowBottom = $top;
            foreach ($row as $column => $point) {
                $left = $x + $column * ($columnW + $gap);
                $textX = $left + self::px(18);
                $textW = $columnW - self::px(18);
                $end   = $this->text($pdf, $textX, $top + self::px(2), $textW, $point['title'], 13.5, 'B', $point['level'] == SiteAuditor::INFO ? self::C['soft'] : self::C['navy'], 2, 'L', 1.4);
                if (!empty($point['detail'])) {
                    $end = $this->text($pdf, $textX, $end + self::px(2), $textW, $point['detail'], 11.25, '', self::C['soft'], 2, 'L', 1.4);
                }
                $end += self::px(2);
                $this->color($pdf, 'fill', $this->levelColor($point['level']));
                $pdf->Rect($left, $top, self::px(4), $end - $top, 'F');
                $rowBottom = max($rowBottom, $end);
            }
            $bottom = $rowBottom;
            $top    = $rowBottom + self::px(18);
        }

        return $bottom;
    }

    /**
     * Grid of cards, three by row, each with the icon of its level; a row takes the height of its tallest card
     *
     * @param  TCPDF                            $pdf    PDF
     * @param  array<int, array<string, mixed>> $points Points
     * @param  float                            $y      Top
     * @return float                                    Bottom
     */
    private function cards($pdf, array $points, float $y): float
    {
        $gap    = self::px(16);
        $w      = (self::W - 2 * self::P - 2 * $gap) / 3;
        $styles = [
            SiteAuditor::CRIT => [[255, 224, 223], [163, 32, 31], 'alert'],
            SiteAuditor::WARN => [[255, 240, 204], [138, 90, 0], 'alert'],
            SiteAuditor::OK   => [self::C['mint'], self::C['navy'], 'check'],
            SiteAuditor::INFO => [[238, 241, 245], self::C['soft'], 'info'],
        ];
        $textX  = self::px(18 + 38 + 14);
        $textW  = $w - $textX - self::px(18);

        // Text of a card from its top, returning its bottom
        $drawText = function (array $point, float $left, float $top) use ($pdf, $textX, $textW): float {
            $end = $this->text($pdf, $left + $textX, $top + self::px(16), $textW, $point['title'], 12, 'B', self::C['navy'], 2, 'L', 1.3);
            if (!empty($point['detail'])) {
                $end = $this->text($pdf, $left + $textX, $end + self::px(3), $textW, $point['detail'], 10.5, '', self::C['soft'], 3, 'L', 1.35);
            }
            return $end;
        };

        $top = $y;
        foreach (array_chunk(array_values($points), 3) as $row) {
            $h = self::px(96);
            foreach ($row as $point) {
                $h = max($h, $this->measure($pdf, function (float $start) use ($drawText, $point): float {
                    return $drawText($point, 0, $start);
                }) + self::px(16));
            }
            foreach ($row as $column => $point) {
                $left = self::P + $column * ($w + $gap);
                $this->color($pdf, 'fill', $point['level'] == SiteAuditor::OK ? [251, 254, 253] : self::C['white']);
                $pdf->RoundedRect($left, $top, $w, $h, self::px(12), self::CORNERS_ALL, 'DF', ['width' => self::px(1), 'color' => self::C['border']]);

                [$background, $color, $icon] = $styles[$point['level']] ?? $styles[SiteAuditor::INFO];
                $this->color($pdf, 'fill', $background);
                $pdf->Circle($left + self::px(18 + 19), $top + self::px(16 + 19), self::px(19), 0, 360, 'F');
                $this->icon($pdf, $icon, $left + self::px(18 + 10), $top + self::px(16 + 10), 18, $color);

                $drawText($point, $left, $top);
            }
            $top += $h + $gap;
        }

        return $top - $gap;
    }

    /**
     * Address bar of a browser, as the visitor sees it: tab, arrows, « Not secure » or the padlock, address
     *
     * @param  TCPDF  $pdf     PDF
     * @param  string $address Address
     * @param  string $tab     Title of the tab
     * @param  bool   $httpsKo Not secure
     * @param  float  $y       Top
     * @return float           Bottom
     */
    private function addressBar($pdf, string $address, string $tab, bool $httpsKo, float $y): float
    {
        global $langs;

        $x      = self::P;
        $w      = self::W - 2 * self::P;
        $tabsH  = self::px(47);
        $h      = $tabsH + self::px(75);
        $radius = self::px(12);

        $this->shadow($pdf, $x, $y, $w, $h, $radius, 18, 40, self::C['navy'], 0.12);
        $this->color($pdf, 'fill', self::C['white']);
        $pdf->RoundedRect($x, $y, $w, $h, $radius, self::CORNERS_ALL, 'DF', ['width' => self::px(1), 'color' => [221, 225, 232]]);
        $this->color($pdf, 'fill', [222, 225, 230]);
        $pdf->RoundedRect($x, $y, $w, $tabsH, $radius, self::CORNERS_TOP, 'F');

        // Dots and tab
        foreach ([[255, 95, 87], [254, 188, 46], [40, 200, 64]] as $index => $dot) {
            $this->color($pdf, 'fill', $dot);
            $pdf->Circle($x + self::px(14 + 5.5 + $index * 19), $y + $tabsH - self::px(12 + 5.5), self::px(5.5), 0, 360, 'F');
        }
        $tabX = $x + self::px(14 + 3 * 11 + 2 * 8 + 8 + 10);
        $tabW = min(self::px(360), $this->textWidth($pdf, $tab, 10.5, '') + self::px(36));
        $this->color($pdf, 'fill', self::C['white']);
        $pdf->RoundedRect($tabX, $y + self::px(9), $tabW, $tabsH - self::px(9), self::px(8), self::CORNERS_TOP, 'F');
        $this->text($pdf, $tabX + self::px(18), $y + self::px(17), $tabW - self::px(34), $tab, 10.5, '', [60, 64, 67], 1, 'L', 1.55);

        // Arrows, then the address field
        $lineY = $y + $tabsH + self::px(12);
        $pdf->SetFont('dejavusans', '', 15);
        $this->color($pdf, 'text', [95, 99, 104]);
        foreach (["\u{2190}" => 18, "\u{2192}" => 53, "\u{21BB}" => 88] as $arrow => $left) {
            $pdf->SetXY($x + self::px($left), $lineY);
            $pdf->Cell(self::px(20), self::px(51), $arrow, 0, 0, 'L', false, '', 0, false, 'T', 'M');
        }

        $fieldX = $x + self::px(123);
        $fieldW = $w - ($fieldX - $x) - self::px(18);
        $this->color($pdf, 'fill', [241, 243, 244]);
        $pdf->RoundedRect($fieldX, $lineY, $fieldW, self::px(51), self::px(24), self::CORNERS_ALL, 'F');
        $left = $fieldX + self::px(20);
        if ($httpsKo) {
            $label  = $langs->transnoentities('AuditReportNotSecure');
            $labelW = self::px(12 + 16 + 4 + 12) + $this->textWidth($pdf, $label, 12.75, 'B');
            $this->color($pdf, 'fill', [252, 232, 230]);
            $pdf->RoundedRect($left, $lineY + self::px(9), $labelW, self::px(33), self::px(16), self::CORNERS_ALL, 'F');
            $this->icon($pdf, 'alert', $left + self::px(12), $lineY + self::px(17.5), 16, [197, 34, 31]);
            $this->text($pdf, $left + self::px(12 + 16 + 4), $lineY + self::px(13), $labelW, $label, 12.75, 'B', [197, 34, 31], 1, 'L', 1.4);
            $left += $labelW + self::px(14);
        } else {
            $this->icon($pdf, 'lock', $left, $lineY + self::px(16.5), 18, [19, 115, 51]);
            $left += self::px(18 + 14);
        }
        $this->text($pdf, $left, $lineY + self::px(10), $fieldW - ($left - $fieldX) - self::px(20), $address, 15, '', [32, 33, 36], 1, 'L', 1.55);

        return $y + $h;
    }

    /**
     * Window of a browser on the cover, showing the home page of the site
     *
     * @param  TCPDF  $pdf     PDF
     * @param  string $domain  Domain
     * @param  bool   $httpsKo Not secure
     * @param  string $capture Screenshot of the home page on a computer
     * @param  float  $x       Left
     * @param  float  $y       Top
     * @param  float  $w       Width
     * @return void
     */
    private function browserWindow($pdf, string $domain, bool $httpsKo, string $capture, float $x, float $y, float $w): void
    {
        global $langs;

        $barH   = self::px(46);
        $h      = $barH + self::px(330);
        $radius = self::px(12);
        $this->shadow($pdf, $x, $y, $w, $h, $radius, 24, 60, self::C['black'], 0.4);

        $this->color($pdf, 'fill', [232, 234, 237]);
        $pdf->RoundedRect($x, $y, $w, $barH, $radius, self::CORNERS_TOP, 'F');
        foreach ([[255, 95, 87], [254, 188, 46], [40, 200, 64]] as $index => $dot) {
            $this->color($pdf, 'fill', $dot);
            $pdf->Circle($x + self::px(14 + 5.5 + $index * 19), $y + $barH / 2, self::px(5.5), 0, 360, 'F');
        }
        $fieldX = $x + self::px(14 + 3 * 11 + 3 * 8);
        $this->color($pdf, 'fill', self::C['white']);
        $pdf->RoundedRect($fieldX, $y + self::px(9), $x + $w - self::px(14) - $fieldX, self::px(28), self::px(14), self::CORNERS_ALL, 'F');
        $left = $fieldX + self::px(14);
        if ($httpsKo) {
            $label = $langs->transnoentities('AuditReportNotSecure');
            $this->icon($pdf, 'alert', $left, $y + self::px(16.5), 13, [197, 34, 31]);
            $this->text($pdf, $left + self::px(17), $y + self::px(13), 60, $label, 9.75, 'B', [197, 34, 31], 1, 'L', 1.55);
            $left += self::px(17 + 8) + $this->textWidth($pdf, $label, 9.75, 'B');
        }
        $this->text($pdf, $left, $y + self::px(13), $x + $w - $left - self::px(28), $domain, 9.75, '', [60, 64, 67], 1, 'L', 1.55);

        $this->screenshot($pdf, $capture, $x, $y + $barH, $w, $h - $barH, $radius, self::CORNERS_BOTTOM);
    }

    /**
     * Window of a browser on the cover when there is no screenshot: the score and the eight domains
     *
     * @param  TCPDF                $pdf       PDF
     * @param  SiteAudit            $object    Site audit
     * @param  array<string, mixed> $synthesis Synthesis by domain
     * @param  array<string, mixed> $result    Result of the audit
     * @param  float                $x         Left
     * @param  float                $y         Top
     * @param  float                $w         Width
     * @return void
     */
    private function scoreWindow($pdf, SiteAudit $object, array $synthesis, array $result, float $x, float $y, float $w): void
    {
        global $langs;

        $h = 104;
        $this->shadow($pdf, $x, $y, $w, $h, self::px(12), 24, 60, self::C['black'], 0.4);
        $this->color($pdf, 'fill', self::C['white']);
        $pdf->RoundedRect($x, $y, $w, $h, self::px(12), self::CORNERS_ALL, 'F');
        $this->color($pdf, 'fill', [232, 234, 237]);
        $pdf->RoundedRect($x, $y, $w, self::px(46), self::px(12), self::CORNERS_TOP, 'F');
        foreach ([[255, 95, 87], [254, 188, 46], [40, 200, 64]] as $index => $dot) {
            $this->color($pdf, 'fill', $dot);
            $pdf->Circle($x + self::px(14 + 5.5 + $index * 19), $y + self::px(23), self::px(5.5), 0, 360, 'F');
        }
        $fieldX = $x + self::px(14 + 3 * 11 + 3 * 8);
        $this->color($pdf, 'fill', self::C['white']);
        $pdf->RoundedRect($fieldX, $y + self::px(9), $x + $w - self::px(14) - $fieldX, self::px(28), self::px(14), self::CORNERS_ALL, 'F');
        $left = $fieldX + self::px(14);
        if (($result['https'] ?? '') !== 'ok') {
            $label = $langs->transnoentities('AuditReportNotSecure');
            $this->icon($pdf, 'alert', $left, $y + self::px(16.5), 13, [197, 34, 31]);
            $this->text($pdf, $left + self::px(17), $y + self::px(13), 60, $label, 9.75, 'B', [197, 34, 31], 1, 'L', 1.55);
            $left += self::px(17 + 8) + $this->textWidth($pdf, $label, 9.75, 'B');
        }
        $this->text($pdf, $left, $y + self::px(13), $x + $w - $left - self::px(28), (string) $object->domain, 9.75, '', [60, 64, 67], 1, 'L', 1.55);

        // Score on the left, the domains on the right
        $level = doliagency_siteaudit_score_level((int) $object->score);
        $color = ['good' => [42, 138, 82], 'average' => [199, 128, 27], 'bad' => [201, 59, 59]][$level] ?? self::C['soft'];
        $this->text($pdf, $x + 8, $y + 20, 60, (string) (int) $object->score, 60, 'heavy', $color, 1, 'C', 1);
        $this->text($pdf, $x + 8, $y + 45, 60, $langs->transnoentities('AuditScoreOutOf'), 13.5, '', self::C['soft'], 1, 'C');
        $this->pill($pdf, $x + 13, $y + 57, SiteAuditor::CRIT, $langs->transnoentities('AuditReportCritical', (int) $object->nb_crit));
        $this->pill($pdf, $x + 13, $y + 65, SiteAuditor::WARN, $langs->transnoentities('AuditReportToImprove', (int) $object->nb_warn));

        $top = $y + 17;
        foreach ($synthesis as $domain) {
            $this->color($pdf, 'fill', $this->levelColor($domain['level']));
            $pdf->Circle($x + 76, $top + 2.6, 1.8, 0, 360, 'F');
            $this->text($pdf, $x + 81, $top, $w - 87, $domain['label'], 11, 'X', self::C['navy'], 1);
            $top += 10.2;
        }
    }

    /**
     * The solution of a domain, on a mint band
     *
     * @param  TCPDF  $pdf      PDF
     * @param  string $solution Solution
     * @param  float  $y        Top
     * @return void
     */
    private function solutionBox($pdf, string $solution, float $y): void
    {
        global $langs;

        $x     = self::P;
        $w     = self::W - 2 * self::P;
        $label = $langs->transnoentities('AuditReportSolution');
        $html  = '<b>' . dol_escape_htmltag($label) . '</b> ' . dol_escape_htmltag($this->typography($solution));
        $textW = $w - self::px(5 + 40);

        $this->setFont($pdf, '', 12);
        $height = $this->measure($pdf, function (float $top) use ($pdf, $html, $textW): float {
            $pdf->writeHTMLCell($textW, 0, 0, $top, $html, 0, 1, false, true, 'L');
            return $pdf->GetY();
        });
        $h = $height + self::px(28);

        $this->color($pdf, 'fill', self::C['mint']);
        $pdf->RoundedRect($x, $y, $w, $h, self::px(10), self::CORNERS_RIGHT, 'F');
        $this->color($pdf, 'fill', self::C['navy']);
        $pdf->Rect($x, $y, self::px(5), $h, 'F');
        $this->setFont($pdf, '', 12);
        $this->color($pdf, 'text', self::C['navy']);
        $pdf->writeHTMLCell($textW, 0, $x + self::px(25), $y + self::px(14), $html, 0, 1, false, true, 'L');
    }

    // ---------------------------------------------------------------- slides

    /**
     * Cover: what the report is about, the home page of the site in a browser
     *
     * @param  TCPDF                 $pdf       PDF
     * @param  SiteAudit             $object    Site audit
     * @param  array<string, mixed>  $synthesis Synthesis
     * @param  array<string, mixed>  $result    Result
     * @param  array<string, string> $dates     Long date and month of the audit
     * @param  array<string, string> $captures  Screenshots
     * @return void
     */
    private function coverSlide($pdf, SiteAudit $object, array $synthesis, array $result, array $dates, array $captures): void
    {
        global $langs, $mysoc;

        $this->slide($pdf, self::C['navy']);
        $centerY = self::px(64 + 280);
        $leftW   = self::px(496);

        // Text on the left, centered on the height of the grid
        $draw = function (float $top) use ($pdf, $object, $langs, $dates, $leftW): float {
            $bottom = $this->eyebrow($pdf, $langs->transnoentities('AuditReportCoverEyebrow', $dates['month']), self::P, $top, $leftW, true);
            $bottom = $this->text($pdf, self::P, $bottom, $leftW, $langs->transnoentities('AuditReportCoverTitle', $object->domain), 37.5, 'title', self::C['white'], 5, 'L', 1.12);
            if (!empty($object->label)) {
                $bottom = $this->text($pdf, self::P, $bottom + self::px(22), $leftW, (string) $object->label, 15.75, '', self::C['light'], 2, 'L', 1.55);
            }
            return $bottom;
        };
        $draw($centerY - $this->measure($pdf, $draw) / 2);

        $windowX = self::P + $leftW + self::px(56);
        $windowW = self::W - self::P - $windowX;
        if (!empty($captures['desktop'])) {
            $this->browserWindow($pdf, (string) $object->domain, ($result['https'] ?? '') !== 'ok', $captures['desktop'], $windowX, $centerY - self::px(376) / 2, $windowW);
        } else {
            $this->scoreWindow($pdf, $object, $synthesis, $result, $windowX, $centerY - 52, $windowW);
        }

        $doliagency = trim($mysoc->name . (!empty($mysoc->town) ? ' · ' . $mysoc->town : ''));
        $this->footer($pdf, $langs->transnoentities('AuditReportPreparedBy', $doliagency), $langs->transnoentities('AuditReportDoneOn', $dates['long']), true);
    }

    /**
     * Summary: the eight domains, their main finding and their level
     *
     * @param  TCPDF                $pdf       PDF
     * @param  SiteAudit            $object    Site audit
     * @param  array<string, mixed> $synthesis Synthesis
     * @return void
     */
    private function summarySlide($pdf, SiteAudit $object, array $synthesis): void
    {
        global $langs;

        $this->slide($pdf, self::C['back']);
        $x = self::P;
        $w = self::W - 2 * self::P;
        $y = $this->title($pdf, $langs->transnoentities('AuditReportSummaryTitle', count($synthesis)), $x, self::P, $w);

        $headH  = self::px(44);
        $rowH   = self::px(46);
        $totalH = self::px(54);
        $h      = $headH + count($synthesis) * $rowH + $totalH;
        $col2   = $x + self::px(403);
        $col3   = $x + self::px(936);
        $radius = self::px(14);

        $this->shadow($pdf, $x, $y, $w, $h, $radius, 10, 30, self::C['navy'], 0.08);
        $this->color($pdf, 'fill', self::C['white']);
        $pdf->RoundedRect($x, $y, $w, $h, $radius, self::CORNERS_ALL, 'F');
        $this->color($pdf, 'fill', self::C['grey']);
        $pdf->RoundedRect($x, $y, $w, $headH, $radius, self::CORNERS_TOP, 'F');
        $pdf->setFontSpacing(self::px(1.6));
        $headY = $y + ($headH - 9 * 0.3528 * 1.2) / 2;
        $this->text($pdf, $x + self::px(22), $headY, 80, mb_strtoupper($langs->transnoentities('AuditReportDomain')), 9, 'heavy', self::C['soft'], 1, 'L', 1.2);
        $this->text($pdf, $col2 + self::px(22), $headY, 120, mb_strtoupper($langs->transnoentities('AuditReportMainFinding')), 9, 'heavy', self::C['violet'], 1, 'L', 1.2);
        $this->text($pdf, $col3 + self::px(22), $headY, 50, mb_strtoupper($langs->transnoentities('AuditReportLevel')), 9, 'heavy', self::C['soft'], 1, 'L', 1.2);
        $pdf->setFontSpacing(0);

        $top = $y + $headH;
        foreach ($synthesis as $domain) {
            $pdf->Line($x, $top, $x + $w, $top, ['width' => self::px(1), 'color' => [238, 241, 245]]);
            $textY = $top + ($rowH - 12 * 0.3528 * 1.55) / 2;
            $this->text($pdf, $x + self::px(22), $textY, $col2 - $x - self::px(30), $domain['label'], 12, 'X', self::C['navy'], 1, 'L', 1.55);
            $this->text($pdf, $col2 + self::px(22), $textY, $col3 - $col2 - self::px(30), $domain['title'], 12, '', self::C['text'], 1, 'L', 1.55);
            $this->pill($pdf, $col3 + self::px(22), $top + ($rowH - self::px(23.6)) / 2, $domain['level']);
            $top += $rowH;
        }

        $this->color($pdf, 'fill', self::C['navy']);
        $pdf->RoundedRect($x, $top, $w, $totalH, $radius, self::CORNERS_BOTTOM, 'F');
        $pdf->Line($col2, $top, $col2, $top + $totalH, ['width' => self::px(1), 'color' => self::C['border2']]);
        $this->text($pdf, $x + self::px(22), $top + ($totalH - 12 * 0.3528 * 1.55) / 2, $col2 - $x - self::px(30), $langs->transnoentities('AuditReportAssessment'), 12, 'X', self::C['white'], 1, 'L', 1.55);
        $this->text($pdf, $col2 + self::px(22), $top + ($totalH - 13.5 * 0.3528 * 1.55) / 2, $w - self::px(430), $langs->transnoentities('AuditSummaryPoints', (int) $object->nb_crit, (int) $object->nb_warn), 13.5, 'X', self::C['yellow'], 1, 'L', 1.55);

        $this->footer($pdf, $langs->transnoentities('AuditReportOf', $object->domain));
    }

    /**
     * A domain to fix: its points under an address bar, beside a screenshot or as cards with the solution
     *
     * @param  TCPDF                 $pdf      PDF
     * @param  SiteAudit             $object   Site audit
     * @param  array<string, mixed>  $slide    Slide
     * @param  array<string, mixed>  $result   Result
     * @param  array<string, string> $captures Screenshots
     * @return void
     */
    private function domainSlide($pdf, SiteAudit $object, array $slide, array $result, array $captures): void
    {
        global $langs;

        $this->slide($pdf, self::C['back']);
        if ($slide['type'] == 'image') {
            $this->imageSlide($pdf, $slide, $captures[$slide['visual']]);
        } else {
            $x = self::P;
            $w = self::W - 2 * self::P;
            $y = $this->eyebrow($pdf, $slide['eyebrow'], $x, self::P, $w);
            $y = $this->title($pdf, $slide['title'], $x, $y, $w);
            if ($slide['type'] == 'bar') {
                $address = preg_replace('~^https?://~', '', rtrim((string) (($result['final_url'] ?? '') ?: $object->url), '/'));
                $y       = $this->addressBar($pdf, (string) $address, (string) (($result['title'] ?? '') ?: $object->domain), !empty($slide['httpsKo']), $y);
                $y       = $this->text($pdf, $x, $y + self::px(10), $w, $langs->transnoentities('AuditReportBarLegend'), 9.75, '', self::C['soft'], 1, 'L', 1.55) + self::px(26);
                $this->bullets($pdf, $slide['points'], $x, $y, $w, 2);
            } else {
                $y = $this->cards($pdf, $slide['points'], $y);
                if (!empty($slide['solution'])) {
                    $this->solutionBox($pdf, $slide['solution'], $y + self::px(20));
                }
            }
        }

        $this->footer($pdf, $langs->transnoentities('AuditReportOf', $object->domain) . ' · ' . $slide['note']);
    }

    /**
     * Slide with a screenshot on the left (a computer window, a phone or a tablet) and the points on the right
     *
     * @param  TCPDF                $pdf     PDF
     * @param  array<string, mixed> $slide   Slide
     * @param  string               $capture Screenshot
     * @return void
     */
    private function imageSlide($pdf, array $slide, string $capture): void
    {
        $visual  = $slide['visual'];
        $layouts = [
            // column, gap, height of the frame, border, radius (CSS pixels)
            'desktop' => [600, 56, 420, 0, 12],
            'mobile'  => [300, 70, 540, 9, 26],
            'tablet'  => [420, 60, 540, 12, 22],
        ];
        [$column, $gap, $frameH, $border, $radius] = $layouts[$visual] ?? $layouts['desktop'];
        $centerY = self::px(64 + 290);
        $x       = self::P;
        $w       = self::px($column);
        $h       = self::px($frameH);
        $y       = $centerY - $h / 2;

        if (!in_array($visual, ['mobile', 'tablet'])) {
            $this->shadow($pdf, $x, $y, $w, $h, self::px($radius), 22, 50, self::C['navy'], 0.22);
            $this->screenshot($pdf, $capture, $x, $y, $w, $h, self::px($radius));
            $pdf->RoundedRect($x, $y, $w, $h, self::px($radius), self::CORNERS_ALL, 'D', ['width' => self::px(1), 'color' => [217, 221, 229]]);
            // What the screenshot shows
            if (!empty($slide['caption'])) {
                $this->text($pdf, $x, $y + $h + self::px(14), $w, $slide['caption'], 9.75, '', self::C['soft'], 2, 'L', 1.45);
            }
        } else {
            $this->color($pdf, 'fill', self::C['navy']);
            $pdf->RoundedRect($x, $y, $w, $h, self::px($radius), self::CORNERS_ALL, 'F');
            $inset = self::px($border);
            $this->screenshot($pdf, $capture, $x + $inset, $y + $inset, $w - 2 * $inset, $h - 2 * $inset, self::px(max(4, $radius - $border)));
        }

        // Points on the right, centered on the height of the grid
        $textX = $x + $w + self::px($gap);
        $textW = self::W - self::P - $textX;
        $draw  = function (float $top) use ($pdf, $slide, $textX, $textW): float {
            $bottom = $this->eyebrow($pdf, $slide['eyebrow'], $textX, $top, $textW);
            if (!empty($slide['figure'])) {
                $bottom = $this->text($pdf, $textX, $bottom, $textW, $slide['figure'], 57, 'heavy', self::C['navy'], 1, 'L', 1) + self::px(6);
            }
            $bottom = $this->title($pdf, $slide['title'], $textX, $bottom, $textW, 36);
            return $this->bullets($pdf, $slide['points'], $textX, $bottom, $textW, 1);
        };
        $draw($centerY - $this->measure($pdf, $draw) / 2);
    }

    /**
     * Action plan: up to three steps, from the urgent fixes to the new site
     *
     * @param  TCPDF                            $pdf    PDF
     * @param  SiteAudit                        $object Site audit
     * @param  array<int, array<string, mixed>> $steps  Steps
     * @return void
     */
    private function planSlide($pdf, SiteAudit $object, array $steps): void
    {
        global $langs;

        $this->slide($pdf, self::C['navy']);
        $x     = self::P;
        $w     = self::W - 2 * self::P;
        $y     = $this->eyebrow($pdf, $langs->transnoentities('AuditReportPlan'), $x, self::P, $w, true);
        $y     = $this->title($pdf, $langs->transnoentities('AuditReportPlanTitle' . count($steps)), $x, $y, $w, 40, true);
        $gap   = self::px(18);
        $count = count($steps);
        $stepW = ($w - ($count - 1) * $gap) / $count;

        // Content of a step from its top, returning its bottom
        $drawStep = function (array $step, float $left, float $top) use ($pdf, $stepW): float {
            $this->pill($pdf, $left + self::px(22), $top + self::px(20), $step['level'], $step['label'], 12, 5);
            $bottom = $this->text($pdf, $left + self::px(22), $top + self::px(20 + 20.4 + 10), $stepW - self::px(44), $step['title'], 16.5, 'title', self::C['white'], 2, 'L', 1.12) + self::px(10);
            foreach ($step['actions'] as $action) {
                $this->text($pdf, $left + self::px(26), $bottom, self::px(10), '•', 11.6, '', self::C['light'], 1, 'L', 1.45);
                $bottom = $this->text($pdf, $left + self::px(40), $bottom, $stepW - self::px(62), $action, 11.6, '', self::C['light'], 3, 'L', 1.45) + self::px(4);
            }
            return $bottom;
        };

        $h = 0;
        foreach ($steps as $step) {
            $h = max($h, $this->measure($pdf, function (float $top) use ($drawStep, $step): float {
                return $drawStep($step, 0, $top);
            }) + self::px(20 - 4));
        }
        foreach ($steps as $index => $step) {
            $left = $x + $index * ($stepW + $gap);
            $this->color($pdf, 'fill', self::C['navy2']);
            $pdf->RoundedRect($left, $y, $stepW, $h, self::px(12), self::CORNERS_ALL, 'DF', ['width' => self::px(1), 'color' => self::C['border2']]);
            $drawStep($step, $left, $y);
        }

        $this->footer($pdf, $langs->transnoentities('AuditReportOf', $object->domain), '', true);
    }

    /**
     * Offers: the recommended one framed, the ways to get in touch with the doliagency
     *
     * @param  TCPDF                $pdf    PDF
     * @param  SiteAudit            $object Site audit
     * @param  array<string, mixed> $result Result
     * @return void
     */
    private function offersSlide($pdf, SiteAudit $object, array $result): void
    {
        global $conf, $langs, $mysoc;

        $this->slide($pdf, self::C['back2']);
        $x = self::P;
        $w = self::W - 2 * self::P;
        $y = $this->eyebrow($pdf, $langs->transnoentities('AuditReportOffersEyebrow'), $x, self::P, $w);
        $y = $this->title($pdf, $langs->transnoentities('AuditReportOffersTitle', doliagency_siteaudit_offer_label((string) $object->offer)), $x, $y, $w);
        $reason = doliagency_siteaudit_offer_reason($result, (string) $object->offer);
        if ($reason !== '') {
            $y = $this->text($pdf, $x, $y - self::px(12), $w, $reason, 12, 'B', self::C['navy'], 1, 'L', 1.55) + self::px(22);
        }

        $gap   = self::px(22);
        $cardW = ($w - 2 * $gap) / 3;

        // Content of an offer from its top, returning its bottom
        $drawOffer = function (string $code, array $offer, float $left, float $top) use ($pdf, $conf, $langs, $object, $cardW): float {
            $best   = $code === $object->offer;
            $innerX = $left + self::px(24);
            $innerW = $cardW - self::px(48);
            $y      = $top + self::px(20 + ($best ? 2 : 0));
            if ($best) {
                $this->pill($pdf, $innerX, $y, SiteAuditor::WARN, $langs->transnoentities('AuditReportRecommended'));
                $y += self::px(23.6);
            } else {
                $pdf->setFontSpacing(self::px(2));
                $y = $this->text($pdf, $innerX, $y, $innerW, mb_strtoupper($langs->transnoentities('DoliAgencyOffer' . ucfirst($code) . 'Tag')), 9, 'heavy', self::C['soft'], 1, 'L', 1.2);
                $pdf->setFontSpacing(0);
            }
            $y = $this->text($pdf, $innerX, $y + self::px(6), $innerW, doliagency_siteaudit_offer_label($code), 16.5, 'title', self::C['navy'], 1, 'L', 1.12);

            // Price, then « HT / mois » on its baseline
            $price  = price($offer['monthly'], 0, $langs, 1, 0, 0, $conf->currency);
            $priceY = $y + self::px(12);
            $this->text($pdf, $innerX, $priceY, $innerW, $price, 33, 'heavy', self::C['navy'], 1, 'L', 1.1);
            $priceW = $this->textWidth($pdf, $price . ' ', 33, 'heavy');
            $this->text($pdf, $innerX + $priceW, $priceY + self::px(25), $innerW - $priceW, $langs->transnoentities('AuditReportPerMonth'), 12, 'heavy', self::C['navy'], 1, 'L', 1.2);
            $y = $priceY + self::px(48.4);

            // Creation struck through in red, offered
            $creation = price($offer['creation'], 0, $langs, 1, 0, 0, $conf->currency) . ' ' . $langs->transnoentities('AuditReportExclTax');
            $label    = $langs->transnoentities('AuditReportCreation') . ' ';
            $lineY    = $y + self::px(6);
            $this->text($pdf, $innerX, $lineY, $innerW, $label, 11.25, 'X', self::C['navy'], 1, 'L', 1.55);
            $creationX = $innerX + $this->textWidth($pdf, $label, 11.25, 'X');
            $creationW = $this->textWidth($pdf, $creation, 11.25, 'semi');
            $this->text($pdf, $creationX, $lineY, $creationW + 1, $creation, 11.25, 'semi', self::C['soft'], 1, 'L', 1.55);
            $pdf->Line($creationX, $lineY + self::px(9.5), $creationX + $creationW, $lineY + self::px(9.5), ['width' => self::px(2), 'color' => self::C['red']]);
            $this->text($pdf, $creationX + $creationW + $this->textWidth($pdf, ' ', 11.25, 'X'), $lineY, $innerW, $langs->transnoentities('AuditReportOffered'), 11.25, 'X', self::C['navy'], 1, 'L', 1.55);
            $y = $lineY + self::px(23.25) + self::px(4);

            foreach (explode('|', $langs->transnoentities('DoliAgencyOffer' . ucfirst($code) . 'Includes')) as $include) {
                $this->icon($pdf, 'check', $innerX, $y + self::px(6), 15, self::C['navy']);
                $y = $this->text($pdf, $innerX + self::px(23), $y + self::px(3), $innerW - self::px(23), $include, 10.9, '', self::C['text'], 2, 'L', 1.55) + self::px(3);
            }

            return $y;
        };

        $h = 0;
        foreach (SiteAuditor::OFFERS as $code => $offer) {
            $h = max($h, $this->measure($pdf, function (float $top) use ($drawOffer, $code, $offer): float {
                return $drawOffer($code, $offer, 0, $top);
            }) + self::px(20));
        }
        $index = 0;
        foreach (SiteAuditor::OFFERS as $code => $offer) {
            $left   = $x + $index * ($cardW + $gap);
            $best   = $code === $object->offer;
            $radius = self::px(14);
            if ($best) {
                $this->shadow($pdf, $left, $y, $cardW, $h, $radius, 20, 50, self::C['navy'], 0.15);
            }
            $this->color($pdf, 'fill', self::C['white']);
            $pdf->RoundedRect($left, $y, $cardW, $h, $radius, self::CORNERS_ALL, 'DF', ['width' => self::px($best ? 3 : 1), 'color' => $best ? self::C['navy'] : self::C['border']]);
            $drawOffer($code, $offer, $left, $y);
            $index++;
        }

        // Ways to get in touch with the doliagency
        $y      += $h + self::px(26);
        $buttons = [];
        if (!empty($mysoc->phone)) {
            $phone     = preg_replace('~[^0-9+]~', '', (string) $mysoc->phone);
            $number    = dol_string_nohtmltag(dol_print_phone((string) $mysoc->phone, (string) $mysoc->country_code, 0, 0, '', ' ', '', '', 0, ''));
            $buttons[] = ['tel', $langs->transnoentities('AuditReportCall', $number), 'tel:' . (strpos($phone, '0') === 0 ? '+33' . substr($phone, 1) : $phone), true];
        }
        if (!empty($mysoc->email)) {
            $buttons[] = ['mail', $langs->transnoentities('AuditReportWrite', $mysoc->email), 'mailto:' . $mysoc->email . '?subject=' . rawurlencode($langs->transnoentities('AuditReportMailSubject', $object->domain)), false];
        }
        $buttonH = self::px(48);
        $widths  = [];
        foreach ($buttons as [$icon, $label]) {
            $widths[] = $this->textWidth($pdf, $label, 12.75, 'heavy') + self::px(24 + 20 + 10 + 24 + 4);
        }
        $left = (self::W - array_sum($widths) - (count($buttons) - 1) * self::px(18)) / 2;
        foreach ($buttons as $index => [$icon, $label, $link, $filled]) {
            $this->color($pdf, 'fill', $filled ? self::C['navy'] : self::C['white']);
            $pdf->RoundedRect($left, $y, $widths[$index], $buttonH, self::px(8), self::CORNERS_ALL, 'DF', ['width' => self::px(2), 'color' => self::C['navy']]);
            $color = $filled ? self::C['white'] : self::C['navy'];
            $this->icon($pdf, $icon, $left + self::px(26), $y + self::px(14), 20, $color);
            $this->text($pdf, $left + self::px(26 + 20 + 10), $y + ($buttonH - 12.75 * 0.3528 * 1.2) / 2, $widths[$index], $label, 12.75, 'heavy', $color, 1, 'L', 1.2);
            $pdf->Link($left, $y, $widths[$index], $buttonH, $link);
            $left += $widths[$index] + self::px(18);
        }

        $this->footer($pdf, trim($mysoc->name . ' · ' . $langs->transnoentities('DoliAgencyOfferConditions', SiteAuditor::OFFER_COMMITMENT_MONTHS), ' ·'));
    }

    // ---------------------------------------------------------------- document

    /**
     * Function to build a document on disk
     *
     * @param  SaturneDocuments $objectDocument  Object source to build document
     * @param  Translate        $outputLangs     Lang object to use for output
     * @param  string           $srcTemplatePath Full path of source filename for generator using a template file
     * @param  int              $hideDetails     Do not show line details
     * @param  int              $hideDesc        Do not show desc
     * @param  int              $hideRef         Do not show ref
     * @param  array            $moreParam       More param (Object/user/etc)
     * @return int                               1 if OK, <=0 if KO
     * @throws Exception
     */
    public function write_file(SaturneDocuments $objectDocument, Translate $outputLangs, string $srcTemplatePath = '', int $hideDetails = 0, int $hideDesc = 0, int $hideRef = 0, array $moreParam = []): int
    {
        global $action, $hookmanager, $langs, $user;

        $moreParam = self::getMoreParam($objectDocument, $moreParam);
        $object    = $moreParam['object'] ?? null;
        if (!($object instanceof SiteAudit)) {
            $this->error = 'ErrorMissingSiteAudit';
            return -1;
        }
        $result = $object->getResult();
        if ((int) $object->status !== SiteAudit::STATUS_DONE || empty($result)) {
            $this->error = $langs->transnoentities('AuditReportNeedsAudit');
            return -1;
        }
        if (empty($moreParam['user'])) {
            $moreParam['user'] = $user;
        }

        $outputLangs->charset_output = 'UTF-8';
        $outputLangs->loadLangs(['main', 'doliagency@doliagency']);
        $langs->loadLangs(['doliagency@doliagency']);

        $moreParam['hideTemplateName'] = 1;
        $moreParam['documentName']     = 'audit_' . dol_sanitizeFileName((string) $object->domain) . '_';
        $file = $this->buildDocumentFilename($objectDocument, $outputLangs, $object, $moreParam);
        if (!is_string($file) || empty($file)) {
            $this->error = $outputLangs->transnoentities('ErrorFileNameCanNotBeBuilt');
            return -1;
        }

        $hookmanager->initHooks(['pdfgeneration']);
        $parameters = ['file' => $file, 'object' => $object, 'outputlangs' => $outputLangs];
        $hookmanager->executeHooks('beforePDFCreation', $parameters, $object, $action);

        // Dates written out: « 3 décembre 2026 », the month in lower case in French
        $auditDate = !empty($object->date_audit) ? (int) $object->date_audit : dol_now();
        $month     = $outputLangs->transnoentitiesnoconv('Month' . dol_print_date($auditDate, '%m', 'tzuserrel'));
        if (strpos((string) $outputLangs->defaultlang, 'fr') === 0) {
            $month = mb_strtolower($month);
        }
        $year  = dol_print_date($auditDate, '%Y', 'tzuserrel');
        $dates = [
            'long'  => ((int) dol_print_date($auditDate, '%d', 'tzuserrel')) . ' ' . $month . ' ' . $year,
            'month' => $month . ' ' . $year,
        ];
        $synthesis = doliagency_siteaudit_synthesis($result);
        $captures  = $object->getCaptures();

        pdf_getInstance([self::W, self::H]);
        $pdf = new TCPDF('L', 'mm', [self::H, self::W], true, 'UTF-8', false, getDolGlobalInt('PDF_USE_A'));
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false, 0);
        $pdf->setCellPaddings(0, 0, 0, 0);
        $pdf->setCellMargins(0, 0, 0, 0);

        // Fonts of the model for the languages written in Latin letters, the font of Dolibarr for the others
        $this->font       = pdf_getPDFFont($outputLangs);
        $fontDir          = dol_buildpath('/doliagency/fonts/', 0);
        $this->brandFonts = $this->font === 'helvetica' && is_file($fontDir . 'nunito400.php');
        if ($this->brandFonts) {
            foreach (self::FONTS as [$family, $style, $fontFile]) {
                $pdf->AddFont($family, $style, $fontDir . $fontFile . '.php');
            }
        }
        $this->shadows = empty(getDolGlobalInt('PDF_USE_A'));

        $pdf->SetTitle($outputLangs->convToOutputCharset($outputLangs->transnoentities('AuditReportTitle', $object->domain)));
        $pdf->SetSubject($outputLangs->transnoentities('SiteAuditReport'));
        $pdf->SetCreator('Dolibarr ' . DOL_VERSION);
        $pdf->SetAuthor($outputLangs->convToOutputCharset($moreParam['user']->getFullName($outputLangs)));
        $pdf->Open();

        $this->slideNumber = 0;
        $this->coverSlide($pdf, $object, $synthesis, $result, $dates, $captures);
        $this->summarySlide($pdf, $object, $synthesis);
        foreach ($this->domainSlides($object, $result, $dates['long'], $captures) as $slide) {
            $this->domainSlide($pdf, $object, $slide, $result, $captures);
        }
        $steps = $this->plan($result);
        if (!empty($steps)) {
            $this->planSlide($pdf, $object, $steps);
        }
        $this->offersSlide($pdf, $object, $result);

        $pdf->Close();
        try {
            $pdf->Output($file, 'F');
        } catch (Exception $exception) {
            $this->error = $exception->getMessage();
            dol_syslog($this->error, LOG_ERR);
            return -1;
        }

        $hookmanager->initHooks(['pdfgeneration']);
        $parameters = ['file' => $file, 'object' => $object, 'outputlangs' => $outputLangs];
        $hookmanager->executeHooks('afterPDFCreation', $parameters, $this, $action);

        dolChmod($file);
        $this->result = ['fullpath' => $file];

        return 1;
    }
}
