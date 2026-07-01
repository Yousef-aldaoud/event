<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class BookingNotification extends Notification
{
    use Queueable;

    protected $event;
    protected $service;
    protected $status;
    protected $reason;

    public function __construct($event, $service, $status, $reason = null)
    {
        $this->event = $event;
        $this->service = $service;
        $this->status = $status;
        $this->reason = $reason;
    }

    public function via($notifiable)
    {
        return ['database'];
    }

    public function toDatabase($notifiable)
    {
        $messages = [
            'new' => 'New booking request for service: ' . $this->service->name,
            'confirmed' => 'Your booking for ' . $this->service->name . ' has been confirmed',
            'cancelled' => 'Your booking for ' . $this->service->name . ' has been cancelled',
            'cancelled_by_organizer' => 'You have cancelled your booking for: ' . $this->service->name,
            'cancelled_by_organizer_provider' => 'Booking for your service "' . $this->service->name . '" has been cancelled by the organizer',
            'cancelled_by_admin' => 'Your booking for service "' . $this->service->name . '" has been cancelled by admin. Reason: ' . $this->reason,

        ];

        return [
            'event_id' => $this->event->id,
            'event_title' => $this->event->title,
            'service_id' => $this->service->id,
            'service_name' => $this->service->name,
            'status' => $this->status,
            'message' => $messages[$this->status] ?? 'Booking status updated',
        ];
    }
}
