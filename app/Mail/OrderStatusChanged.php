<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Contracts\Queue\ShouldQueue;

class OrderStatusChanged extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public array $payload;

    public function __construct(array $payload)
    {
        $this->payload = $payload;
    }

    public function build()
    {
        $order = $this->payload['order'];

        return $this->subject('Order '.$order->order_number.' is now '.ucfirst($order->status).' — '.config('shop.name'))
                    ->markdown('emails.orders.status-changed')
                    ->with($this->payload);
    }
}
