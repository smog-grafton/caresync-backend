<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\Invoice;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Config;

class EmailService
{
    /**
     * Send invoice email
     */
    public function sendInvoice(Invoice $invoice, string $email, ?string $subject = null, ?string $message = null): bool
    {
        try {
            // Configure SMTP from settings
            $this->configureSMTP();

            $subject = $subject ?? 'Invoice #' . $invoice->invoice_number;
            $message = $message ?? 'Please find attached invoice for your review.';

            // TODO: Generate PDF invoice
            // $pdf = $this->generateInvoicePDF($invoice);

            Mail::send('emails.invoice', [
                'invoice' => $invoice,
                'custom_message' => $message,
            ], function ($mail) use ($email, $subject) {
                $mail->to($email)
                     ->subject($subject);
                // ->attach($pdf->output(), 'invoice.pdf');
            });

            return true;
        } catch (\Exception $e) {
            Log::error('Failed to send invoice email: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Configure SMTP settings from database
     */
    protected function configureSMTP(): void
    {
        $mailer = Setting::get('smtp_mailer', 'log');
        $host = Setting::get('smtp_host', '');
        $port = Setting::get('smtp_port', 587);
        $username = Setting::get('smtp_username', '');
        $password = Setting::get('smtp_password', '');
        $encryption = Setting::get('smtp_encryption', 'tls');
        $fromAddress = Setting::get('mail_from_address', 'noreply@caresync.com');
        $fromName = Setting::get('mail_from_name', 'CareSync');

        Config::set('mail.default', $mailer);
        Config::set('mail.mailers.smtp.host', $host);
        Config::set('mail.mailers.smtp.port', $port);
        Config::set('mail.mailers.smtp.username', $username);
        Config::set('mail.mailers.smtp.password', $password);
        Config::set('mail.mailers.smtp.encryption', $encryption);
        Config::set('mail.from.address', $fromAddress);
        Config::set('mail.from.name', $fromName);
    }

    /**
     * Generate PDF invoice (placeholder)
     */
    protected function generateInvoicePDF(Invoice $invoice)
    {
        // TODO: Implement PDF generation using DomPDF or similar
        // For now, return null
        return null;
    }

    /**
     * Format currency based on settings
     */
    public static function formatCurrency(float $amount): string
    {
        $symbol = Setting::get('currency_symbol', '$');
        $decimalSeparator = Setting::get('decimal_separator', '.');
        $thousandsSeparator = Setting::get('thousands_separator', ',');

        return $symbol . number_format($amount, 2, $decimalSeparator, $thousandsSeparator);
    }
}
