<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Cart;
use App\Models\Order;
use App\Models\Product;
use App\Models\Shipping;
use App\User;
use PDF;
use Notification;
use Helper;
use Illuminate\Support\Str;
use App\Notifications\StatusNotification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use App\Mail\OrderPlaced;
use App\Mail\OrderStatusChanged;

class OrderController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $orders=Order::orderBy('id','DESC')->paginate(10);
        return view('backend.order.index')->with('orders',$orders);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $this->validate($request,[
            'first_name'    => 'string|required|max:120',
            'last_name'     => 'string|required|max:120',
            'address1'      => 'string|required|max:255',
            'address2'      => 'string|nullable|max:255',
            'country'       => 'string|nullable|max:120',
            'coupon'        => 'nullable|numeric',
            'phone'         => ['required','string','min:7','max:20','regex:/^[0-9+()\-\s]+$/'],
            'post_code'     => 'string|nullable|max:20',
            'email'         => 'required|email|max:191',
            'payment_method'=> 'required|in:cod,jazzcash,easypaisa',
        ]);

        // If user is logged in, ensure they actually have items in cart
        if (Auth::check()) {
            if (empty(Cart::where('user_id', Auth::id())->where('order_id', null)->first())) {
                request()->session()->flash('error','Cart is Empty !');
                return back();
            }
        } else {
            if (!session('cart') || count(session('cart')) === 0) {
                request()->session()->flash('error','Cart is Empty !');
                return back();
            }
        }

        $shippingCost = (float) config('shop.shipping', 0);

        $order = new Order();
        $order_data = $request->only([
            'first_name','last_name','address1','address2','country','post_code','phone','email','payment_method',
        ]);
        $order_data['order_number']  = 'ORD-'.strtoupper(Str::random(10));
        $order_data['user_id']       = Auth::id();
        $order_data['shipping_id']   = null;
        //$order_data['delivery_charge']= $shippingCost;
        $order_data['sub_total']     = (float) Helper::totalCartPrice();
        $order_data['quantity']      = (int)  Helper::cartCount();

        if (session('coupon')) {
            $order_data['coupon']       = (float) session('coupon')['value'];
            $order_data['total_amount'] = (float) ($order_data['sub_total'] + $shippingCost - $order_data['coupon']);
        } else {
            $order_data['total_amount'] = (float) ($order_data['sub_total'] + $shippingCost);
        }
        $order_data['status']         = 'new';
        $order_data['payment_status'] = 'Unpaid';
        $order->fill($order_data);

        try {
            DB::transaction(function () use ($order, $request) {
                $order->save();

                // For logged-in users, link DB cart rows to this order then decrement
                if (Auth::check()) {
                    Cart::where('user_id', Auth::id())
                        ->where('order_id', null)
                        ->update(['order_id' => $order->id]);

                    $order->load('cart.product.sizes');
                    foreach ($order->cart as $line) {
                        $this->decrementStockForLine($line);
                    }
                } else {
                    // For guest orders, persist session cart to the DB then decrement
                    $sessionCart = session('cart', []);
                    foreach ($sessionCart as $line) {
                        $product = Product::find($line['product_id'] ?? null);
                        if (!$product) {
                            continue;
                        }
                        $cartRow = new Cart();
                        $cartRow->order_id   = $order->id;
                        $cartRow->product_id = $product->id;
                        $cartRow->size       = $line['size'] ?? null;
                        $cartRow->price      = (float) ($line['price'] ?? $product->price);
                        $cartRow->quantity   = (int) ($line['quantity'] ?? 0);
                        $cartRow->amount     = (float) ($line['amount'] ?? $cartRow->price * $cartRow->quantity);
                        $cartRow->status     = 'new';
                        $cartRow->save();

                        $this->decrementStockForLine((object) [
                            'product'  => $product,
                            'size'     => $line['size'] ?? null,
                            'quantity' => $line['quantity'] ?? 0,
                        ]);
                    }
                }
            });
        } catch (\Throwable $e) {
            Log::error('Order creation failed: '.$e->getMessage());
            request()->session()->flash('error','Could not place your order. Please try again.');
            return back()->withInput();
        }

        // Admin in-app notification
        $admin = User::where('role','admin')->first();
        if ($admin) {
            $details = [
                'title'     => 'New order placed ('.$order->order_number.')',
                'actionURL' => route('order.show', $order->id),
                'fas'       => 'fa-file-alt',
            ];
            Notification::send($admin, new StatusNotification($details));
        }

        // Send order confirmation email to user + admin (log driver)
        $this->sendOrderPlacedEmails($order);

        // Build a complete WhatsApp message with order details, items, totals and customer info
        $order->loadMissing('cart.product');
        $message = $this->buildOrderWhatsappMessage($order);
        session()->flash('whatsapp_link', Helper::whatsappLink($message));

        // clear cart & coupon after order
        session()->forget('cart');
        session()->forget('coupon');

        request()->session()->flash('success','Your order '.$order->order_number.' has been placed successfully.');
        return redirect()->route('home');
    }

    private function decrementStockForLine($line): void
    {
        $product = $line->product ?? null;
        if (!$product) {
            return;
        }
        $qty = (int) ($line->quantity ?? 0);
        if ($qty < 1) {
            return;
        }
        if (!empty($line->size)) {
            $sizeRow = $product->sizes()->where('size', $line->size)->first();
            if ($sizeRow) {
                $sizeRow->stock = max(0, (int) $sizeRow->stock - $qty);
                $sizeRow->save();
            }
            $product->stock = (int) $product->sizes()->sum('stock');
            $product->save();
        } else {
            $product->stock = max(0, (int) $product->stock - $qty);
            $product->save();
        }
    }

    private function sendOrderPlacedEmails(Order $order): void
    {
        try {
            $adminEmail = config('shop.email');
            $userEmail  = $order->email;

            $payload = ['order' => $order->loadMissing('cart.product')];

            if (filter_var($userEmail, FILTER_VALIDATE_EMAIL)) {
                Mail::to($userEmail)->send(new OrderPlaced($payload));
            }
            if ($adminEmail && filter_var($adminEmail, FILTER_VALIDATE_EMAIL) && $adminEmail !== $userEmail) {
                Mail::to($adminEmail)->send(new OrderPlaced($payload));
            }
        } catch (\Throwable $e) {
            Log::warning('Order email send failed: '.$e->getMessage());
        }
    }

    private function sendOrderStatusEmails(Order $order, ?string $previousStatus = null): void
    {
        try {
            $adminEmail = config('shop.email');
            $userEmail  = $order->email;

            $payload = [
                'order'  => $order->loadMissing('cart.product'),
                'previous_status' => $previousStatus,
            ];

            if (filter_var($userEmail, FILTER_VALIDATE_EMAIL)) {
                Mail::to($userEmail)->send(new OrderStatusChanged($payload));
            }
            if ($adminEmail && filter_var($adminEmail, FILTER_VALIDATE_EMAIL) && $adminEmail !== $userEmail) {
                Mail::to($adminEmail)->send(new OrderStatusChanged($payload));
            }
        } catch (\Throwable $e) {
            Log::warning('Order status email send failed: '.$e->getMessage());
        }
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $order=Order::find($id);
        // return $order;
        return view('backend.order.show')->with('order',$order);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $order=Order::find($id);
        return view('backend.order.edit')->with('order',$order);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        $this->validate($request,[
            'status'=>'required|in:new,process,delivered,cancel'
        ]);

        $order = Order::find($id);
        if (!$order) {
            request()->session()->flash('error','Order not found');
            return redirect()->route('order.index');
        }

        $previousStatus = $order->status;
        $newStatus      = $request->input('status');

        // Restore per-size / aggregate stock when transitioning INTO 'cancel' from a non-cancel state
        $shouldRestore = ($newStatus === 'cancel') && ($previousStatus !== 'cancel');

        try {
            DB::transaction(function () use ($order, $newStatus, $shouldRestore) {
                if ($shouldRestore) {
                    $order->load('cart.product.sizes');
                    foreach ($order->cart as $line) {
                        $product = $line->product;
                        if (!$product) {
                            continue;
                        }
                        if ($line->size) {
                            $sizeRow = $product->sizes()->where('size', $line->size)->first();
                            if ($sizeRow) {
                                $sizeRow->stock = (int) $sizeRow->stock + (int) $line->quantity;
                                $sizeRow->save();
                            }
                            $product->stock = (int) $product->sizes()->sum('stock');
                            $product->save();
                        } else {
                            $product->stock = (int) $product->stock + (int) $line->quantity;
                            $product->save();
                        }
                    }
                }

                $order->status = $newStatus;
                $order->save();
            });
        } catch (\Throwable $e) {
            Log::error('Order update failed: '.$e->getMessage());
            request()->session()->flash('error','Could not update order. Please try again.');
            return back();
        }

        $this->sendOrderStatusEmails($order, $previousStatus);

        request()->session()->flash('success','Successfully updated order');
        return redirect()->route('order.index');
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $order=Order::find($id);
        if($order){
            $status=$order->delete();
            if($status){
                request()->session()->flash('success','Order Successfully deleted');
            }
            else{
                request()->session()->flash('error','Order can not deleted');
            }
            return redirect()->route('order.index');
        }
        else{
            request()->session()->flash('error','Order can not found');
            return redirect()->back();
        }
    }

    public function orderTrack(){
        return view('frontend.pages.order-track');
    }

    public function productTrackOrder(Request $request){
        $request->validate([
            'order_number' => 'required|string|max:64',
        ]);

        $orderNumber = trim((string) $request->order_number);

        // Look up the order by its number. Guest visitors can track any order
        // using just the number; logged-in users still get scoped to their own
        // account so they cannot see other people's orders.
        $query = Order::where('order_number', $orderNumber);
        if (Auth::check()) {
            $query->where('user_id', Auth::id());
        }
        $order = $query->first();

        if (!$order) {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json([
                    'ok'    => false,
                    'error' => 'Invalid order number. Please try again.',
                ], 404);
            }
            request()->session()->flash('error','Invalid order number please try again');
            return back();
        }

        $statusMessages = [
            'new'       => 'Your order has been placed. Please wait.',
            'process'   => 'Your order is under processing. Please wait.',
            'delivered' => 'Your order has been successfully delivered.',
            'cancel'    => 'Your order has been cancelled. Please contact us if you have any questions.',
        ];
        $statusKey = $order->status ?: 'new';
        $message   = $statusMessages[$statusKey]
            ?? 'Your order status: '.ucfirst($statusKey).'.';
        $level     = $statusKey === 'cancel' ? 'error' : 'success';

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'ok'      => true,
                'level'   => $level,
                'message' => $message,
                'order'   => [
                    'order_number'  => $order->order_number,
                    'name'          => trim($order->first_name.' '.$order->last_name),
                    'email'         => $order->email,
                    'phone'         => $order->phone,
                    'status'        => $statusKey,
                    'status_label'  => ucfirst($statusKey),
                    'placed_at'     => optional($order->created_at)->format('d M Y, h:i A'),
                    'total'         => Helper::currency($order->total_amount),
                    'payment'       => strtoupper($order->payment_method ?? ''),
                    'payment_status'=> $order->payment_status,
                ],
            ]);
        }

        request()->session()->flash($level, $message);
        return redirect()->route('home');
    }

    // PDF generate
    public function pdf(Request $request){
        $order=Order::getAllOrder($request->id);
        // return $order;
        $file_name=$order->order_number.'-'.$order->first_name.'.pdf';
        // return $file_name;
        $pdf=PDF::loadview('backend.order.pdf',compact('order'));
        return $pdf->download($file_name);
    }

    // Build a complete WhatsApp message for an order (used by both store() and admin resend)
    private function buildOrderWhatsappMessage(Order $order): string
    {
        $order->loadMissing('cart.product');
        $lines = [];
        $lines[] = "*New Order Placed* — ".$order->order_number;
        $lines[] = "Placed: ".$order->created_at->format('d M Y, h:i A');
        $lines[] = "";
        $lines[] = "*Customer*";
        $lines[] = "Name: ".$order->first_name.' '.$order->last_name;
        $lines[] = "Phone: ".$order->phone;
        $lines[] = "Email: ".$order->email;
        $address = $order->address1.($order->address2 ? ', '.$order->address2 : '');
        $lines[] = "Address: ".$address.($order->post_code ? ' ('.$order->post_code.')' : '');
        if (!empty($order->country)) {
            $lines[] = "Country: ".$order->country;
        }
        $lines[] = "";
        $lines[] = "*Items*";
        foreach ($order->cart as $line) {
            $title = $line->product->title ?? 'Item';
            $size  = $line->size ? ' (Size: '.$line->size.')' : '';
            $lines[] = "• ".$title.$size." x".(int) $line->quantity." — ".Helper::currency($line->amount);
        }
        $lines[] = "";
        $lines[] = "*Totals*";
        $lines[] = "Subtotal: ".Helper::currency($order->sub_total);
        if ((float) $order->coupon > 0) {
            $lines[] = "Coupon: -".Helper::currency($order->coupon);
        }
        $lines[] = "Shipping: ".Helper::currency($order->delivery_charge);
        $lines[] = "*Total: ".Helper::currency($order->total_amount)."*";
        $lines[] = "";
        $lines[] = "Payment: ".strtoupper($order->payment_method)." (".$order->payment_status.")";
        $lines[] = "";
        $lines[] = "Please confirm my order. Thank you.";
        return implode("\n", $lines);
    }

    // Admin: regenerate the WhatsApp confirmation link for an existing order
    public function whatsappResend(Request $request, $id)
    {
        $order = Order::with('cart.product')->find($id);
        if (!$order) {
            request()->session()->flash('error','Order not found');
            return redirect()->route('order.index');
        }

        $message = $this->buildOrderWhatsappMessage($order);
        session()->flash('whatsapp_link', Helper::whatsappLink($message));
        request()->session()->flash('success','WhatsApp link generated for order '.$order->order_number.'.');

        return redirect()->route('order.index');
    }
    // Income chart
    public function incomeChart(Request $request){
        $year=\Carbon\Carbon::now()->year;
        // dd($year);
        $items=Order::with(['cart_info'])->whereYear('created_at',$year)->where('status','delivered')->get()
            ->groupBy(function($d){
                return \Carbon\Carbon::parse($d->created_at)->format('m');
            });
            // dd($items);
        $result=[];
        foreach($items as $month=>$item_collections){
            foreach($item_collections as $item){
                $amount=$item->cart_info->sum('amount');
                // dd($amount);
                $m=intval($month);
                // return $m;
                isset($result[$m]) ? $result[$m] += $amount :$result[$m]=$amount;
            }
        }
        $data=[];
        for($i=1; $i <=12; $i++){
            $monthName=date('F', mktime(0,0,0,$i,1));
            $data[$monthName] = (!empty($result[$i]))? number_format((float)($result[$i]), 2, '.', '') : 0.0;
        }
        return $data;
    }
}
