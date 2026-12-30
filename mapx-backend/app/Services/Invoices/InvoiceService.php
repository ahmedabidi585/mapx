<?php

namespace App\Services\Invoices;

use App\Models\Invoice;
use App\Models\TokenPurchase;
use Illuminate\Support\Facades\Storage;

class InvoiceService
{
    public function __construct(private readonly InvoicePdfGenerator $pdfGenerator) {}

    public function issueForPurchase(TokenPurchase $purchase): Invoice
    {
        $existing = Invoice::query()->where('token_purchase_id', $purchase->id)->first();

        if ($existing) {
            return $existing;
        }

        $number = 'MX-INV-'.$purchase->paid_at?->format('Y').'-'.str_pad((string) $purchase->id, 6, '0', STR_PAD_LEFT);
        $issuedAt = $purchase->paid_at ?? now();

        $invoice = Invoice::create([
            'token_purchase_id' => $purchase->id,
            'user_id' => $purchase->user_id,
            'invoice_number' => $number,
            'amount' => $purchase->amount,
            'currency' => $purchase->currency,
            'tokens' => $purchase->total_tokens,
            'status' => 'ISSUED',
            'issued_at' => $issuedAt,
        ]);

        $pdf = $this->pdfGenerator->generate($invoice, $purchase, $purchase->user);
        $path = "invoices/{$number}.pdf";
        Storage::disk('invoices')->put($path, $pdf);
        $invoice->update(['pdf_path' => $path]);

        return $invoice->refresh();
    }

    public function downloadContents(Invoice $invoice): string
    {
        if ($invoice->pdf_path && Storage::disk('invoices')->exists($invoice->pdf_path)) {
            return Storage::disk('invoices')->get($invoice->pdf_path);
        }

        return $this->pdfGenerator->generate($invoice, $invoice->purchase, $invoice->user);
    }
}
