<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ScheduledReportMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param array<string, int> $severityCounts */
    public function __construct(
        public string $reportName,
        public string $periodLabel,
        public int $totalAlerts,
        public int $openAlerts,
        public array $severityCounts,
        public string $artifactPath,
        public string $fileName,
        public string $mimeType,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->reportName}: {$this->periodLabel}");
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.scheduled-report',
            text: 'mail.scheduled-report-text',
        );
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        return [
            Attachment::fromStorageDisk('local', $this->artifactPath)->as($this->fileName)->withMime($this->mimeType),
        ];
    }
}
