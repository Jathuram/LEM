<?php
declare(strict_types=1);

/**
 * Pure-PHP PDF 1.4 Invoice Builder for EMS (Zero External Dependencies).
 * Generates a crisp, single-page A4 invoice PDF with vector lines, shading,
 * Helvetica / Helvetica-Bold typography, and proper PDF string escaping.
 */
class SimplePdfInvoice
{
    private float $pageW = 595.28; // A4 width in pt
    private float $pageH = 841.89; // A4 height in pt
    private string $stream = '';

    private function esc(string $text): string
    {
        // Convert UTF-8 to safe ASCII/Latin-1 for standard Helvetica
        $conv = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        $s = $conv !== false ? $conv : $text;
        $s = preg_replace('/[\r\n\t]+/', ' ', $s) ?? $s;
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
    }

    private function rgbFill(float $r, float $g, float $b): void
    {
        $this->stream .= sprintf("%.3F %.3F %.3F rg\n", $r, $g, $b);
    }

    private function rgbStroke(float $r, float $g, float $b): void
    {
        $this->stream .= sprintf("%.3F %.3F %.3F RG\n", $r, $g, $b);
    }

    private function rect(float $x, float $yTop, float $w, float $h, string $style = 'f'): void
    {
        $y = $this->pageH - $yTop - $h;
        $this->stream .= sprintf("%.2F %.2F %.2F %.2F re %s\n", $x, $y, $w, $h, $style);
    }

    private function line(float $x1, float $y1Top, float $x2, float $y2Top, float $width = 0.6): void
    {
        $this->stream .= sprintf("%.2F w %.2F %.2F m %.2F %.2F l S\n", $width, $x1, $this->pageH - $y1Top, $x2, $this->pageH - $y2Top);
    }

    private function text(float $x, float $yTop, string $str, string $font = 'F1', float $size = 10, float $r = 0.11, float $g = 0.11, float $b = 0.10): void
    {
        $y = $this->pageH - $yTop;
        $this->rgbFill($r, $g, $b);
        $this->stream .= sprintf("BT /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n", $font, $size, $x, $y, $this->esc($str));
    }

    private function textRight(float $rightX, float $yTop, string $str, string $font = 'F1', float $size = 10, float $r = 0.11, float $g = 0.11, float $b = 0.10): void
    {
        // Approximate Helvetica glyph width for reliable right-alignment
        $w = strlen($str) * $size * ($font === 'F2' ? 0.56 : 0.52);
        $this->text($rightX - $w, $yTop, $str, $font, $size, $r, $g, $b);
    }

    public function buildInvoice(array $booking, array $items, array $studio): string
    {
        $brand = (string)($studio['site_name'] ?? 'EMS');
        $loc   = (string)($studio['contact_location'] ?? 'Colombo & Islandwide, Sri Lanka');
        $phone = (string)($studio['contact_phone'] ?? '+94 11 234 5678');
        $email = (string)($studio['contact_email'] ?? 'concierge@aurelia.test');

        // Top burgundy header band
        $this->rgbFill(0.431, 0.137, 0.212); // #6e2336
        $this->rect(0, 0, $this->pageW, 108, 'f');

        $this->text(42, 46, $brand, 'F2', 26, 1, 1, 1);
        $this->text(42, 68, 'Event Planning & Management System', 'F1', 10, 0.93, 0.85, 0.87);
        $this->text(42, 84, $loc, 'F1', 9, 0.90, 0.80, 0.83);

        $this->textRight(553, 44, 'BOOKING INVOICE', 'F2', 18, 1, 1, 1);
        $this->textRight(553, 66, 'Ref: ' . (string)$booking['reference'], 'F2', 11, 1, 1, 1);
        $issued = !empty($booking['created_at']) ? date('d M Y', strtotime((string)$booking['created_at'])) : date('d M Y');
        $this->textRight(553, 84, 'Issued: ' . $issued, 'F1', 9.5, 0.93, 0.85, 0.87);

        // Status pill
        $status = (string)($booking['status'] ?? 'Pending');
        if ($status === 'Confirmed') {
            $this->rgbFill(0.918, 0.957, 0.929);
            $stColor = [0.118, 0.353, 0.220];
        } elseif ($status === 'Declined') {
            $this->rgbFill(0.984, 0.918, 0.918);
            $stColor = [0.553, 0.133, 0.133];
        } else {
            $this->rgbFill(0.980, 0.949, 0.871);
            $stColor = [0.478, 0.318, 0.071];
        }
        $this->rect(453, 124, 100, 24, 'f');
        $this->text(468, 140, strtoupper($status), 'F2', 9, $stColor[0], $stColor[1], $stColor[2]);

        // Two-column info cards
        $this->text(42, 140, 'INVOICE DETAILS', 'F2', 8.5, 0.431, 0.137, 0.212);
        $this->rgbStroke(0.88, 0.87, 0.85);
        $this->line(42, 152, 553, 152, 0.8);

        // Left: Customer
        $this->text(42, 174, 'BILLED TO', 'F2', 8.5, 0.42, 0.40, 0.37);
        $this->text(42, 192, (string)($booking['customer_name'] ?? 'Customer'), 'F2', 11.5);
        $this->text(42, 209, (string)($booking['customer_email'] ?? ''), 'F1', 9.5, 0.32, 0.30, 0.28);
        $this->text(42, 224, (string)($booking['customer_phone'] ?? ''), 'F1', 9.5, 0.32, 0.30, 0.28);

        // Right: Event Details
        $eventDate = !empty($booking['event_date']) ? date('d M Y', strtotime((string)$booking['event_date'])) : '';
        $this->text(300, 174, 'EVENT DETAILS', 'F2', 8.5, 0.42, 0.40, 0.37);
        $this->text(300, 192, (string)($booking['event_type_name'] ?? '') . ' - ' . (string)($booking['package_name'] ?? ''), 'F2', 10.5);
        $this->text(300, 209, 'Date: ' . $eventDate . '   |   Guests: ' . (int)($booking['guest_count'] ?? 0), 'F1', 9.5, 0.32, 0.30, 0.28);
        $venue = (string)($booking['location'] ?? '');
        if (strlen($venue) > 46) {
            $venue = substr($venue, 0, 43) . '...';
        }
        $this->text(300, 224, 'Venue: ' . $venue, 'F1', 9.5, 0.32, 0.30, 0.28);

        // Table Header
        $y = 264;
        $this->rgbFill(0.965, 0.961, 0.949);
        $this->rect(42, $y, 511, 28, 'f');
        $this->rgbStroke(0.84, 0.82, 0.79);
        $this->line(42, $y, 553, $y, 0.8);
        $this->line(42, $y + 28, 553, $y + 28, 0.8);

        $this->text(52, $y + 18, 'DESCRIPTION', 'F2', 8.5, 0.28, 0.26, 0.24);
        $this->text(300, $y + 18, 'TYPE', 'F2', 8.5, 0.28, 0.26, 0.24);
        $this->text(368, $y + 18, 'QTY', 'F2', 8.5, 0.28, 0.26, 0.24);
        $this->textRight(465, $y + 18, 'UNIT (LKR)', 'F2', 8.5, 0.28, 0.26, 0.24);
        $this->textRight(543, $y + 18, 'AMOUNT (LKR)', 'F2', 8.5, 0.28, 0.26, 0.24);

        $y += 28;

        // Base package row
        $baseRowDesc = (string)($booking['package_name'] ?? 'Package') . ' (Base Package)';
        $this->text(52, $y + 19, substr($baseRowDesc, 0, 44), 'F2', 9.5);
        $this->text(300, $y + 19, 'Base', 'F1', 9, 0.42, 0.40, 0.37);
        $this->text(372, $y + 19, '1', 'F1', 9);
        $this->textRight(465, $y + 19, number_format((float)$booking['base_price'], 2), 'F1', 9);
        $this->textRight(543, $y + 19, number_format((float)$booking['base_price'], 2), 'F2', 9);
        $this->rgbStroke(0.90, 0.89, 0.87);
        $this->line(42, $y + 30, 553, $y + 30, 0.5);
        $y += 30;

        // Line items
        foreach ($items as $item) {
            if ($y > 620) {
                break; // Keep cleanly on single A4 page
            }
            $name = substr((string)$item['service_name'], 0, 44);
            $isInc = ($item['mode'] ?? '') === 'included';
            $typeLabel = $isInc ? 'Included' : (($item['unit'] ?? '') === 'per_guest' ? 'Per Guest' : 'Add-on');
            $qty = (string)(int)($item['quantity'] ?? 1);
            $unitStr = $isInc ? '0.00' : number_format((float)$item['unit_price'], 2);
            $lineStr = $isInc ? 'Included' : number_format((float)$item['line_total'], 2);

            $this->text(52, $y + 19, $name, 'F1', 9.5);
            $this->text(300, $y + 19, $typeLabel, 'F1', 9, 0.42, 0.40, 0.37);
            $this->text(372, $y + 19, $qty, 'F1', 9);
            $this->textRight(465, $y + 19, $unitStr, 'F1', 9);
            $this->textRight(543, $y + 19, $lineStr, 'F1', 9);
            $this->rgbStroke(0.90, 0.89, 0.87);
            $this->line(42, $y + 30, 553, $y + 30, 0.5);
            $y += 30;
        }

        // Total Summary Box
        $y += 18;
        $this->rgbFill(0.969, 0.933, 0.941); // soft burgundy tint #f7eef0
        $this->rect(300, $y, 253, 44, 'f');
        $this->rgbStroke(0.431, 0.137, 0.212);
        $this->line(300, $y, 553, $y, 1.4);

        $this->text(314, $y + 27, 'ESTIMATED TOTAL', 'F2', 10, 0.431, 0.137, 0.212);
        $totalText = 'LKR ' . number_format((float)$booking['estimated_total'], 2);
        $this->textRight(541, $y + 27, $totalText, 'F2', 13, 0.11, 0.11, 0.10);

        // Notes
        $notes = trim((string)($booking['notes'] ?? ''));
        if ($notes !== '') {
            $ny = max($y + 74, 520);
            $this->text(42, $ny, 'CUSTOMER NOTES', 'F2', 8.5, 0.42, 0.40, 0.37);
            $wrapped = wordwrap($notes, 92, "\n");
            $lines = array_slice(explode("\n", $wrapped), 0, 4);
            $ly = $ny + 18;
            foreach ($lines as $ln) {
                $this->text(42, $ly, $ln, 'F1', 9.2, 0.30, 0.28, 0.26);
                $ly += 14;
            }
        }

        // Footer
        $this->rgbStroke(0.86, 0.84, 0.81);
        $this->line(42, 760, 553, 760, 0.7);
        $this->text(42, 780, 'Thank you for choosing ' . $brand . '!', 'F2', 9.5, 0.431, 0.137, 0.212);
        $this->text(42, 796, 'Phone: ' . $phone . '   |   Email: ' . $email, 'F1', 8.5, 0.42, 0.40, 0.37);
        $this->text(42, 810, 'This is a computer-generated booking invoice. All amounts are in Sri Lankan Rupees (LKR).', 'F1', 8, 0.50, 0.48, 0.45);

        return $this->compilePdf();
    }

    private function compilePdf(): string
    {
        $objects = [];
        $objects[] = "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n";
        $objects[] = "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n";
        $objects[] = sprintf(
            "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>\nendobj\n",
            $this->pageW,
            $this->pageH
        );
        $objects[] = "4 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>\nendobj\n";
        $objects[] = "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>\nendobj\n";
        $len = strlen($this->stream);
        $objects[] = "6 0 obj\n<< /Length {$len} >>\nstream\n{$this->stream}endstream\nendobj\n";

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= $obj;
        }
        $xrefPos = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        for ($i = 1; $i < $count; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF";

        return $pdf;
    }
}
