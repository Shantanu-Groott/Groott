<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Zero-dependency pure-PHP A4 Landscape PDF generator for verified student certificates.
 * Embeds vector borders, official institute credential details, signatories, a clickable
 * verification link annotation, and a crisp scannable vector QR code.
 */
final class CertificatePdfService
{
    public static function render(array $cert): string
    {
        $pageW = 842.0; // A4 Landscape width (pt)
        $pageH = 595.0; // A4 Landscape height (pt)

        $studentName = (string)($cert['student_name'] ?? 'Student');
        $rollNo      = (string)($cert['roll_no'] ?? '');
        $title       = (string)($cert['title'] ?? 'Certificate of Completion');
        $description = (string)($cert['description'] ?? '');
        $certCode    = (string)($cert['cert_code'] ?? '');
        $issuedOn    = (string)($cert['issued_on'] ?? '');
        $issuedBy    = trim((string)($cert['issued_by'] ?? ''));
        $instructor  = trim((string)($cert['instructor'] ?? ''));
        $category    = (string)($cert['category_label'] ?? 'Verified Credential');
        $verifyUrl   = (string)($cert['verify_url'] ?? '');

        $stream = [];

        // Background tint & outer certificate border
        $stream[] = '0.985 0.992 0.988 rg';
        $stream[] = "0 0 {$pageW} {$pageH} re f";
        $stream[] = '1 1 1 rg';
        $stream[] = '24 24 794 547 re f';

        // Outer forest green frame + inner gold accent border
        $stream[] = '0.110 0.294 0.196 RG';
        $stream[] = '3 w';
        $stream[] = '28 28 786 539 re S';
        $stream[] = '0.780 0.620 0.210 RG';
        $stream[] = '1.2 w';
        $stream[] = '38 38 766 519 re S';

        // Top accent bar & seal emblem
        $stream[] = '0.110 0.294 0.196 rg';
        $stream[] = '56 522 730 4 re f';

        // Header text
        $stream[] = self::textCentered('F2', 17, 'KALAVANTA EDUTECH INSTITUTE OF TECHNOLOGY', $pageW / 2, 488, '0.094 0.200 0.141');
        $stream[] = self::textCentered('F1', 9.5, 'CENTER FOR ADVANCED ENGINEERING, CYBERSECURITY & SYSTEMS ARCHITECTURE', $pageW / 2, 468, '0.384 0.455 0.404');

        // Category + Credential code
        $stream[] = self::textCentered('F2', 9.5, strtoupper($category . '  |  CREDENTIAL ID: ' . $certCode), $pageW / 2, 434, '0.176 0.416 0.310');

        // Certificate Title
        $titleLines = self::wrapText($title, 46);
        $y = 402;
        foreach (array_slice($titleLines, 0, 2) as $tLine) {
            $stream[] = self::textCentered('F2', 22, $tLine, $pageW / 2, $y, '0.094 0.200 0.141');
            $y -= 28;
        }

        $stream[] = self::textCentered('F3', 12, 'This official credential proudly certifies that', $pageW / 2, $y - 4, '0.384 0.455 0.404');

        // Recipient Name
        $nameY = $y - 40;
        $stream[] = self::textCentered('F2', 26, $studentName, $pageW / 2, $nameY, '0.110 0.294 0.196');

        // Underline below name
        $stream[] = '0.176 0.416 0.310 RG 1.4 w';
        $stream[] = sprintf('246 %.1F m 596 %.1F l S', $nameY - 8, $nameY - 8);

        if ($rollNo !== '') {
            $stream[] = self::textCentered('F1', 10.5, 'Student Roll No: ' . $rollNo, $pageW / 2, $nameY - 26, '0.384 0.455 0.404');
        }

        // Description lines
        $descY = $nameY - 56;
        foreach (array_slice(self::wrapText($description, 78), 0, 3) as $dLine) {
            $stream[] = self::textCentered('F1', 11.5, $dLine, $pageW / 2, $descY, '0.180 0.255 0.204');
            $descY -= 17;
        }

        // Divider above signatures & QR
        $stream[] = '0.840 0.890 0.855 RG 0.8 w';
        $stream[] = '64 166 m 778 166 l S';

        // Left signature: Verified Course Instructor (render only when verified in DB)
        if ($instructor !== '') {
            $stream[] = '0.180 0.255 0.204 RG 0.8 w';
            $stream[] = '64 102 m 244 102 l S';
            $stream[] = self::textAt('F3', 13, $instructor, 64, 110, '0.094 0.200 0.141');
            $stream[] = self::textAt('F2', 9.5, $instructor, 64, 86, '0.094 0.200 0.141');
            $stream[] = self::textAt('F1', 8.5, 'Course Instructor  |  Issued: ' . $issuedOn, 64, 72, '0.384 0.455 0.404');
        } else {
            $stream[] = self::textAt('F1', 8.5, 'Issued: ' . $issuedOn, 64, 72, '0.384 0.455 0.404');
        }

        // Right signature: Verified Issuer / Authorized Signatory (render only when verified in DB)
        if ($issuedBy !== '') {
            $stream[] = '0.180 0.255 0.204 RG 0.8 w';
            $stream[] = '598 102 m 778 102 l S';
            $stream[] = self::textAt('F3', 13, $issuedBy, 598, 110, '0.094 0.200 0.141');
            $stream[] = self::textAt('F2', 9.5, $issuedBy, 598, 86, '0.094 0.200 0.141');
            $stream[] = self::textAt('F1', 8.5, 'Authorized Signatory  |  Kalavanta Edutech', 598, 72, '0.384 0.455 0.404');
        }

        // Bottom Center: Vector QR Code + Verification URL
        $qrX = 381.0;
        $qrY = 72.0;
        $qrDrawSize = 80.0;
        if ($verifyUrl !== '') {
            $matrix = QrMatrix::encode($verifyUrl);
            $n = count($matrix);
            $quiet = 1;
            $cell = $qrDrawSize / ($n + ($quiet * 2));

            // Quiet zone white box + subtle border
            $stream[] = '1 1 1 rg';
            $stream[] = sprintf('%.2F %.2F %.2F %.2F re f', $qrX, $qrY, $qrDrawSize, $qrDrawSize);
            $stream[] = '0.840 0.890 0.855 RG 0.6 w';
            $stream[] = sprintf('%.2F %.2F %.2F %.2F re S', $qrX, $qrY, $qrDrawSize, $qrDrawSize);

            $stream[] = '0.094 0.200 0.141 rg';
            for ($r = 0; $r < $n; $r++) {
                for ($c = 0; $c < $n; $c++) {
                    if ($matrix[$r][$c]) {
                        $rx = $qrX + (($c + $quiet) * $cell);
                        // PDF Y grows upward, QR rows grow downward
                        $ry = $qrY + $qrDrawSize - (($r + $quiet + 1) * $cell);
                        $stream[] = sprintf('%.2F %.2F %.2F %.2F re f', $rx, $ry, $cell + 0.05, $cell + 0.05);
                    }
                }
            }

            $stream[] = self::textCentered('F2', 7.5, 'SCAN QR OR VERIFY ONLINE:', $pageW / 2, 58, '0.176 0.416 0.310');
            $stream[] = self::textCentered('F1', 7.5, $verifyUrl, $pageW / 2, 47, '0.384 0.455 0.404');
        }

        $contentStr = implode("\n", $stream) . "\n";

        // Build clean PDF object graph (1:Catalog, 2:Pages, 3:Page, 4:Contents, 5:F1, 6:F2, 7:F3, 8:LinkAnnot)
        $hasLink = $verifyUrl !== '';
        $annotsEntry = $hasLink ? ' /Annots [8 0 R]' : '';

        $objects = [
            1 => "<< /Type /Catalog /Pages 2 0 R >>",
            2 => "<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
            3 => "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 842 595] /Resources << /Font << /F1 5 0 R /F2 6 0 R /F3 7 0 R >> >> /Contents 4 0 R{$annotsEntry} >>",
            4 => "<< /Length " . strlen($contentStr) . " >>\nstream\n{$contentStr}endstream",
            5 => "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>",
            6 => "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>",
            7 => "<< /Type /Font /Subtype /Type1 /BaseFont /Times-BoldItalic /Encoding /WinAnsiEncoding >>",
        ];

        if ($hasLink) {
            $escUri = self::escapePdfString($verifyUrl);
            $objects[8] = "<< /Type /Annot /Subtype /Link /Rect [260 42 582 154] /Border [0 0 0] /A << /Type /Action /S /URI /URI ({$escUri}) >> >>";
        }

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [0 => 0];
        foreach ($objects as $num => $body) {
            $offsets[$num] = strlen($pdf);
            $pdf .= "{$num} 0 obj\n{$body}\nendobj\n";
        }

        $xrefOffset = strlen($pdf);
        $totalObjs = count($objects) + 1;
        $pdf .= "xref\n0 {$totalObjs}\n";
        $pdf .= "0000000000 65535 f \n";
        foreach ($objects as $num => $_) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$num]);
        }
        $pdf .= "trailer\n<< /Size {$totalObjs} /Root 1 0 R >>\nstartxref\n{$xrefOffset}\n%%EOF\n";

        return $pdf;
    }

    private static function textAt(string $font, float $size, string $text, float $x, float $y, string $rgb): string
    {
        $escaped = self::escapePdfString(self::toWinAnsi($text));
        return sprintf("BT /%s %.1F Tf %s rg %.2F %.2F Td (%s) Tj ET", $font, $size, $rgb, $x, $y, $escaped);
    }

    private static function textCentered(string $font, float $size, string $text, float $centerX, float $y, string $rgb): string
    {
        $clean = self::toWinAnsi($text);
        $factor = ($font === 'F2') ? 0.54 : 0.49;
        $approxW = strlen($clean) * $size * $factor;
        $x = max(48.0, $centerX - ($approxW / 2));
        return self::textAt($font, $size, $clean, $x, $y, $rgb);
    }

    private static function wrapText(string $text, int $maxChars): array
    {
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? '');
        if ($text === '') {
            return [''];
        }
        return explode("\n", wordwrap($text, $maxChars, "\n", true));
    }

    private static function toWinAnsi(string $text): string
    {
        if (function_exists('iconv')) {
            $converted = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
            if (is_string($converted) && $converted !== '') {
                return $converted;
            }
        }
        return preg_replace('/[^\x20-\x7E]/', '?', $text) ?? '';
    }

    private static function escapePdfString(string $s): string
    {
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', ' ', ' '], $s);
    }
}
