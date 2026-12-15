<?php

namespace App\Mail;

use App\Models\VehicleMovement;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class VehicleMovementMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param string $event requested, approved, declined or cancelled */
    public function __construct(
        public VehicleMovement $movement,
        public string $event,
        public string $fullName,
    ) {}

    public function envelope(): Envelope
    {
        $subject = [
            'requested' => 'New vehicle request',
            'approved' => 'Vehicle request approved',
            'declined' => 'Vehicle request declined',
            'cancelled' => 'Vehicle trip cancelled',
        ][$this->event];

        return new Envelope(subject: "SPMS - {$subject} ({$this->movement->chit_number})");
    }

    public function content(): Content
    {
        $frontendUrl = rtrim((string) config('app.frontend_url'), '/');
        $timezone = config('app.display_timezone');

        // Someone who sent a request has no account to open it with
        $readerHasAccount = $this->event === 'requested' || $this->movement->requested_by !== null;

        return new Content(view: 'emails.vehicle_movement', with: [
            'leaves' => $this->movement->planned_departure_at->copy()->setTimezone($timezone)->format('D j M Y, H:i'),
            'returns' => $this->movement->planned_return_at->copy()->setTimezone($timezone)->format('D j M Y, H:i'),
            'readerHasAccount' => $readerHasAccount,
            'url' => $frontendUrl === '' || ! $readerHasAccount ? null : "{$frontendUrl}/vehicle-movement?chit={$this->movement->id}",
        ]);
    }
}
