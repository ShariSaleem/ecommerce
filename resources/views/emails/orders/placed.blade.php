@component('mail::message')
# Order placed

Hi {{ $order->first_name }},

Thank you for your order. We've received it and our team will process it shortly.

**Order number:** {{ $order->order_number }}
**Placed on:** {{ $order->created_at->format('d M Y, h:i A') }}
**Total:** {{ Helper::currency($order->total_amount) }}
**Payment method:** {{ strtoupper($order->payment_method) }}
**Delivery to:** {{ $order->address1 }}{{ $order->address2 ? ', '.$order->address2 : '' }}

@component('mail::table')
| Product | Size | Qty | Price | Total |
| :------ | :--: | :-: | ----: | ----: |
@foreach($order->cart as $line)
| {{ $line->product->title ?? 'Item' }} | {{ $line->size ?? '-' }} | {{ (int) $line->quantity }} | {{ Helper::currency($line->price) }} | {{ Helper::currency($line->amount) }} |
@endforeach
@endcomponent

@if($order->cart->count() === 0)
@component('mail::panel')
Your cart line items are summarised in the order record. View full details by replying to this email.
@endcomponent
@endif

If you have any questions, message us on WhatsApp at **{{ Helper::shopPhone() }}** or reply to this email.

Thanks,<br>
{{ config('shop.name') }} — {{ Helper::shopAddress() }}
@endcomponent
