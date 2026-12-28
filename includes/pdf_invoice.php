<?php
/**
 * Pure-PHP Minimal PDF 1.4 Generator for ButterCrunch Order Invoices
 * Zero external dependencies; outputs valid downloadable PDF binary.
 */
function bc_pdf_escape(string $text): string {
    // Replace ₹ with "Rs." for standard Helvetica Type1 encoding compatibility
    $text = str_replace('₹', 'Rs. ', $text);
    $text = preg_replace('/[^\x20-\x7E]/', ' ', $text);
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
}

function bc_output_invoice_pdf(array $order, array $items, array $customer): void {
    $lines = [];
    $y = 760;

    $addText = function (float $x, float $yPos, int $size, string $text, bool $bold = false) use (&$lines) {
        $font = $bold ? 'F2' : 'F1';
        $safe = bc_pdf_escape($text);
        $lines[] = sprintf("BT /%s %d Tf %.2f %.2f Td (%s) Tj ET", $font, $size, $x, $yPos, $safe);
    };
    $addLine = function (float $x1, float $y1, float $x2, float $y2) use (&$lines) {
        $lines[] = sprintf("%.2f %.2f m %.2f %.2f l S", $x1, $y1, $x2, $y2);
    };

    // Header
    $addText(45, $y, 20, 'BUTTERCRUNCH ARTISAN BAKERY', true);
    $addText(420, $y, 14, 'TAX INVOICE', true);
    $y -= 18;
    $addText(45, $y, 9, 'Every Bite, Pure Delight | Surat, Gujarat 394190 | support@buttercrunch.com');
    $y -= 12;
    $addLine(45, $y, 550, $y);
    $y -= 20;

    // Order Meta
    $addText(45, $y, 10, 'Order Number: ' . $order['order_number'], true);
    $addText(340, $y, 10, 'Date: ' . date('d M Y, h:i A', strtotime($order['created_at'])));
    $y -= 15;
    $addText(45, $y, 10, 'Payment: ' . $order['payment_method'] . ' (' . ($order['payment_status'] ?? 'Pending') . ')');
    $addText(340, $y, 10, 'Status: ' . $order['order_status']);
    $y -= 22;

    // Bill / Ship To
    $addText(45, $y, 10, 'Customer: ' . ($customer['name'] ?? 'Customer') . ' (' . ($customer['email'] ?? '') . ')', true);
    $y -= 14;
    $addrLines = explode("\n", str_replace("\r", '', (string)$order['shipping_address']));
    foreach (array_slice($addrLines, 0, 5) as $al) {
        $addText(45, $y, 9, trim($al));
        $y -= 12;
    }
    $y -= 10;
    $addLine(45, $y, 550, $y);
    $y -= 16;

    // Table Header
    $addText(45, $y, 10, 'Item Description', true);
    $addText(320, $y, 10, 'Qty', true);
    $addText(380, $y, 10, 'Rate (INR)', true);
    $addText(475, $y, 10, 'Total (INR)', true);
    $y -= 8;
    $addLine(45, $y, 550, $y);
    $y -= 16;

    // Items
    foreach ($items as $it) {
        if ($y < 120) break;
        $name = mb_substr($it['name'] . (!empty($it['weight']) ? ' (' . $it['weight'] . ')' : ''), 0, 48);
        $qty = (int)$it['quantity'];
        $rate = (float)$it['price'];
        $lineTotal = $qty * $rate;
        $addText(45, $y, 9, $name);
        $addText(324, $y, 9, (string)$qty);
        $addText(380, $y, 9, 'Rs. ' . number_format($rate, 2));
        $addText(475, $y, 9, 'Rs. ' . number_format($lineTotal, 2));
        $y -= 16;
    }

    $y -= 6;
    $addLine(320, $y, 550, $y);
    $y -= 16;

    // Totals
    $addText(340, $y, 10, 'Subtotal:');
    $addText(475, $y, 10, 'Rs. ' . number_format((float)$order['subtotal'], 2));
    $y -= 14;

    if ((float)$order['discount'] > 0) {
        $addText(340, $y, 10, 'Coupon Discount:');
        $addText(475, $y, 10, '-Rs. ' . number_format((float)$order['discount'], 2));
        $y -= 14;
    }
    if ((float)($order['shipping_fee'] ?? 0) > 0) {
        $addText(340, $y, 10, 'Delivery Charge:');
        $addText(475, $y, 10, 'Rs. ' . number_format((float)$order['shipping_fee'], 2));
        $y -= 14;
    }
    if ((float)($order['gift_wrap_fee'] ?? 0) > 0) {
        $addText(340, $y, 10, 'Gift Wrapping:');
        $addText(475, $y, 10, 'Rs. ' . number_format((float)$order['gift_wrap_fee'], 2));
        $y -= 14;
    }

    if ($diff = bcUnitemizedPaise($order)) {
        $addText(340, $y, 10, 'Unitemized difference:');
        $addText(475, $y, 10, 'Rs. ' . number_format($diff/100, 2));
        $y -= 14;
    }
    $addLine(320, $y + 4, 550, $y + 4);
    $y -= 12;
    $addText(340, $y, 12, 'Grand Total:', true);
    $addText(475, $y, 12, 'Rs. ' . number_format((float)$order['total_amount'], 2), true);

    $y -= 40;
    $addText(45, $y, 9, 'Thank you for choosing ButterCrunch! Baked fresh in small batches.');

    $stream = implode("\n", $lines);
    $objects = [];
    $objects[] = "1 0 obj << /Type /Catalog /Pages 2 0 R >> endobj";
    $objects[] = "2 0 obj << /Type /Pages /Kids [3 0 R] /Count 1 >> endobj";
    $objects[] = "3 0 obj << /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >> endobj";
    $objects[] = "4 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> endobj";
    $objects[] = "5 0 obj << /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >> endobj";
    $objects[] = "6 0 obj << /Length " . strlen($stream) . " >> stream\n" . $stream . "\nendstream endobj";

    $pdf = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $obj) {
        $offsets[] = strlen($pdf);
        $pdf .= $obj . "\n";
    }
    $xrefPos = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objects) + 1) . "\n";
    $pdf .= "0000000000 65535 f \n";
    for ($i = 1; $i <= count($objects); $i++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }
    $pdf .= "trailer << /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" . $xrefPos . "\n%%EOF";

    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="ButterCrunch-Invoice-' . preg_replace('/[^A-Za-z0-9\-]/', '', $order['order_number']) . '.pdf"');
    header('Content-Length: ' . strlen($pdf));
    echo $pdf;
    exit;
}
