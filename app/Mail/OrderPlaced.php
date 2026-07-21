<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Contracts\Queue\ShouldQueue;

class OrderPlaced extends Mailable implements ShouldQueue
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

        return $this->subject('Order '.$order->order_number.' placed — '.config('shop.name'))
                    ->markdown('emails.orders.placed')
                    ->with($this->payload);
    }
}
