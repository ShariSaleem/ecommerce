@component('mail::message')
# Order status update

Hi {{ $order->first_name }},

The status of your order **{{ $order->order_number }}** has been updated.

@component('mail::panel')
**New status:** {{ ucfirst($order->status) }}
@endcomponent

@if($order->status === 'cancel')
Your order has been cancelled. Any per-size stock we held has been returned to inventory. If you have any questions please reply to this email.
@elseif($order->status === 'delivered')
Your order has been delivered. We hope you enjoy it — please leave a review from your account.
@else
We are currently processing your order. We'll send another update when it ships.
@endif

**Total:** {{ Helper::currency($order->total_amount) }}
**Payment method:** {{ strtoupper($order->payment_method) }}

You can reach us on WhatsApp at **{{ Helper::shopPhone() }}** or by replying to this email.

Thanks,<br>
{{ config('shop.name') }} — {{ Helper::shopAddress() }}
@endcomponent
