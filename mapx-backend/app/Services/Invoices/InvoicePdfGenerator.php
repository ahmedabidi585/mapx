<?php

namespace App\Services\Invoices;

use App\Models\Invoice;
use App\Models\TokenPurchase;
use App\Models\User;

/**
 * Dependency-free PDF generator producing a clean, printable MAP X invoice.
 */
class InvoicePdfGenerator
{
    public function generate(Invoice $invoice, TokenPurchase $purchase, User $customer): string
    {
        $lines = [
            ['MAP X — TOKEN INVOICE', 22],
            ['', 8],
            ["Invoice Number: {$invoice->invoice_number}", 11],
            ['Issued At: '.$invoice->issued_at?->format('Y-m-d H:i:s').' UTC', 11],
            ["Payment Reference: {$purchase->payment_reference}", 11],
            ["Status: {$invoice->status}", 11],
            ['', 8],
            ['Billed To', 13],
            ["{$customer->name}", 11],
            ["{$customer->email}", 11],
            ['', 8],
            ['Purchase Details', 13],
            ["Package: {$purchase->package->name}", 11],
            ["Base Tokens: {$purchase->token_amount}", 11],
            ["Bonus Tokens: {$purchase->bonus_tokens}", 11],
            ["Total Tokens Credited: {$invoice->tokens}", 11],
            ['', 8],
            ["Amount Paid: {$invoice->amount} {$invoice->currency}", 14],
            ['', 10],
            ['MAP X Tokens are internal service credits, not currency or cryptocurrency.', 9],
            ['Tokens are non-transferable and redeemable only for MAP X ECU services.', 9],
        ];

        $content = "BT\n/F1 12 Tf\n50 790 Td\n";
        $first = true;

        foreach ($lines as [$text, $size]) {
            $escaped = $this->escape($text);
            if (! $first) {
                $content .= "0 -".($size + 8)." Td\n";
            }
            $content .= "/F1 {$size} Tf ({$escaped}) Tj\n";
            $first = false;
        }

        $content .= "ET\n";
        $content .= "0.88 0.02 0.02 RG 3 w 50 815 m 545 815 l S\n";

        $objects = [];
        $objects[1] = "<< /Type /Catalog /Pages 2 0 R >>";
        $objects[2] = "<< /Type /Pages /Kids [3 0 R] /Count 1 >>";
        $objects[3] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>";
        $objects[4] = '<< /Length '.strlen($content)." >>\nstream\n{$content}endstream";
        $objects[5] = "<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>";

        $pdf = "%PDF-1.4\n";
        $offsets = [0];

        foreach ($objects as $number => $object) {
            $offsets[$number] = strlen($pdf);
            $pdf .= "{$number} 0 obj\n{$object}\nendobj\n";
        }

        $xrefPosition = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objects) + 1)."\n";
        $pdf .= "0000000000 65535 f \n";

        for ($i = 1; $i <= count($objects); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }

        $pdf .= "trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\n";
        $pdf .= "startxref\n{$xrefPosition}\n%%EOF\n";

        return $pdf;
    }

    private function escape(string $text): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $text);
    }
}
