<?php

namespace App\Http\Controllers;
use Auth;
use Illuminate\Http\Request;
use App\Models\Product;
use App\Models\Wishlist;
use App\Models\Cart;
use Illuminate\Support\Str;
use Helper;
class CartController extends Controller
{
    protected $product=null;
    public function __construct(Product $product){
        $this->product=$product;
    }

    public function addToCart(Request $request){
        $request->validate([
            'slug' => 'required|string',
        ]);
        $product = Product::where('slug', $request->slug)->first();
        // return $product;
        if (empty($product)) {
            request()->session()->flash('error','Invalid Products');
            return back();
        }

        // calculate discounted unit price
        $after_price = ($product->price-($product->price*$product->discount)/100);

        // Guest cart (session-based)
        if (!Auth::check()) {
            $cart = session('cart', []);
            $key = $product->id . '|';
            if (isset($cart[$key])) {
                $cart[$key]['quantity'] = (int) $cart[$key]['quantity'] + 1;
                $cart[$key]['amount'] = $after_price * $cart[$key]['quantity'];
            } else {
                $cart[$key] = [
                    'product_id' => $product->id,
                    'slug' => $product->slug,
                    'title' => $product->title,
                    'photo' => $product->photo,
                    'price' => $after_price,
                    'quantity' => 1,
                    'amount' => $after_price,
                    'size' => null,
                ];
            }
            session(['cart' => $cart]);
            request()->session()->flash('success','Product successfully added to cart');
            return back();
        }

        $already_cart = Cart::where('user_id', auth()->user()->id)->where('order_id',null)->where('product_id', $product->id)->first();
        // return $already_cart;
        if($already_cart) {
            // dd($already_cart);
            $already_cart->quantity = $already_cart->quantity + 1;
            // use discounted price when increasing amount
            $already_cart->amount = $after_price + $already_cart->amount;
            // return $already_cart->quantity;
            if ($already_cart->product->stock < $already_cart->quantity || $already_cart->product->stock <= 0) return back()->with('error','Stock not sufficient!.');
            $already_cart->save();
            
        }else{
            
            $cart = new Cart;
            $cart->user_id = auth()->user()->id;
            $cart->product_id = $product->id;
            $cart->price = $after_price;
            $cart->quantity = 1;
            $cart->amount=$cart->price*$cart->quantity;
            if ($cart->product->stock < $cart->quantity || $cart->product->stock <= 0) return back()->with('error','Stock not sufficient!.');
            $cart->save();
            $wishlist=Wishlist::where('user_id',auth()->user()->id)->where('cart_id',null)->update(['cart_id'=>$cart->id]);
        }
        request()->session()->flash('success','Product successfully added to cart');
        return back();       
    }  

    public function singleAddToCart(Request $request){
        $request->validate([
            'slug'      =>  'required|string',
            'quant'     =>  'required|array|min:1',
            'quant.1'   =>  'required|integer|min:1',
            'size'      =>  'required|string',
        ]);


        $product = Product::where('slug', $request->slug)->first();
        $size = $request->input('size');

        if (empty($product)) {
            request()->session()->flash('error','Invalid Products');
            return back();
        }

        // discounted unit price
        $after_price = ($product->price-($product->price*$product->discount)/100);

        // Guest cart (session-based)
        if (!Auth::check()) {
            $qty = (int) ($request->quant[1] ?? 1);
            if ($qty < 1 || empty($product)) {
                return back()->with('error', 'Invalid Products');
            }

            // stock check (per size if exists)
            $sizeStock = $product->sizes()->where('size', $size)->value('stock');
            $availableStock = $sizeStock !== null ? (int) $sizeStock : (int) $product->stock;
            if ($availableStock < $qty) {
                return back()->with('error','Stock not sufficient for selected size!.');
            }

            $cart = session('cart', []);
            $key = $product->id . '|' . $size;
            if (isset($cart[$key])) {
                $cart[$key]['quantity'] = (int) $cart[$key]['quantity'] + $qty;
            } else {
                $cart[$key] = [
                    'product_id' => $product->id,
                    'slug' => $product->slug,
                    'title' => $product->title,
                    'photo' => $product->photo,
                    'price' => $after_price,
                    'quantity' => $qty,
                    'size' => $size,
                    'amount' => 0,
                ];
            }
            $cart[$key]['amount'] = $after_price * $cart[$key]['quantity'];
            session(['cart' => $cart]);
            request()->session()->flash('success','Product successfully added to cart.');
            return back();
        }

        // Check per-size stock if defined, otherwise fall back to product stock
        $sizeStock = $product->sizes()->where('size', $size)->value('stock');
        $availableStock = $sizeStock !== null ? (int) $sizeStock : (int) $product->stock;

        if($availableStock < $request->quant[1]){
            return back()->with('error','Selected size is out of stock, you can add other products.');
        }
        if ( ($request->quant[1] < 1) || empty($product) ) {
            request()->session()->flash('error','Invalid Products');
            return back();
        }    

        $already_cart = Cart::where('user_id', auth()->user()->id)
                            ->where('order_id',null)
                            ->where('product_id', $product->id)
                            ->where('size', $size)
                            ->first();

        // return $already_cart;

        if($already_cart) {
            $already_cart->quantity = $already_cart->quantity + $request->quant[1];
            // increase amount using discounted price
            $already_cart->amount = ($after_price * $request->quant[1]) + $already_cart->amount;

            // recompute available stock for this size
            $sizeStock = $product->sizes()->where('size', $size)->value('stock');
            $availableStock = $sizeStock !== null ? (int) $sizeStock : (int) $product->stock;
            if ($availableStock < $already_cart->quantity || $availableStock <= 0) {
                return back()->with('error','Stock not sufficient for selected size!.');
            }

            $already_cart->save();
            
        }else{
            
            $cart = new Cart;
            $cart->user_id = auth()->user()->id;
            $cart->product_id = $product->id;
            $cart->price = $after_price;
            $cart->quantity = $request->quant[1];
            $cart->size = $size;
            $cart->amount=($after_price * $request->quant[1]);
            if ($availableStock < $cart->quantity || $availableStock <= 0) {
                return back()->with('error','Stock not sufficient for selected size!.');
            }
            // return $cart;
            $cart->save();
        }
        request()->session()->flash('success','Product successfully added to cart.');
        return back();       
    } 
    
    public function cartDelete(Request $request){
        if (!Auth::check()) {
            $cart = session('cart', []);
            $key = $request->id;
            if (isset($cart[$key])) {
                unset($cart[$key]);
                session(['cart' => $cart]);
                request()->session()->flash('success','Cart successfully removed');
                return back();
            }
            request()->session()->flash('error','Error please try again');
            return back();
        }

        $cart = Cart::find($request->id);
        if ($cart) {
            $cart->delete();
            request()->session()->flash('success','Cart successfully removed');
            return back();  
        }
        request()->session()->flash('error','Error please try again');
        return back();       
    }     

    public function cartUpdate(Request $request){
        // dd($request->all());
        if (!Auth::check()) {
            $cart = session('cart', []);
            if (!$request->quant) {
                return back()->with('error', 'Cart Invalid!');
            }
            foreach ($request->quant as $k => $quant) {
                $key = $request->qty_id[$k] ?? null;
                if (!$key || !isset($cart[$key])) {
                    continue;
                }
                $quant = (int) $quant;
                if ($quant < 1) {
                    unset($cart[$key]);
                    continue;
                }
                $product = Product::find($cart[$key]['product_id']);
                if ($product) {
                    $size = $cart[$key]['size'] ?? null;
                    if ($size) {
                        $sizeStock = $product->sizes()->where('size', $size)->value('stock');
                        $availableStock = $sizeStock !== null ? (int) $sizeStock : (int) $product->stock;
                    } else {
                        $availableStock = (int) $product->stock;
                    }
                    $quant = min($quant, max(0, $availableStock));
                }
                $cart[$key]['quantity'] = $quant;
                $cart[$key]['amount'] = ((float) $cart[$key]['price']) * $quant;
            }
            session(['cart' => $cart]);
            return back()->with('success', 'Cart successfully updated!');
        }

        if($request->quant){
            $error = array();
            $success = '';
            // return $request->quant;
            foreach ($request->quant as $k=>$quant) {
                // return $k;
                $id = $request->qty_id[$k];
                // return $id;
                $cart = Cart::find($id);
                // return $cart;
                if($quant > 0 && $cart) {
                    // return $quant;
                    $product = $cart->product;
                    // determine available stock for this cart line (respect size if present)
                    if ($cart->size) {
                        $sizeStock = $product->sizes()->where('size', $cart->size)->value('stock');
                        $availableStock = $sizeStock !== null ? (int) $sizeStock : (int) $product->stock;
                    } else {
                        $availableStock = (int) $product->stock;
                    }

                    if($availableStock < $quant){
                        request()->session()->flash('error','Out of stock for selected size');
                        return back();
                    }
                    $cart->quantity = ($availableStock > $quant) ? $quant  : $availableStock;
                    if ($availableStock <=0) continue;
                    $after_price=($product->price-($product->price*$product->discount)/100);
                    $cart->amount = $after_price * $quant;
                    // return $cart->price;
                    $cart->save();
                    $success = 'Cart successfully updated!';
                }else{
                    $error[] = 'Cart Invalid!';
                }
            }
            return back()->with($error)->with('success', $success);
        }else{
            return back()->with('Cart Invalid!');
        }    
    }

    // public function addToCart(Request $request){
    //     // return $request->all();
    //     if(Auth::check()){
    //         $qty=$request->quantity;
    //         $this->product=$this->product->find($request->pro_id);
    //         if($this->product->stock < $qty){
    //             return response(['status'=>false,'msg'=>'Out of stock','data'=>null]);
    //         }
    //         if(!$this->product){
    //             return response(['status'=>false,'msg'=>'Product not found','data'=>null]);
    //         }
    //         // $session_id=session('cart')['session_id'];
    //         // if(empty($session_id)){
    //         //     $session_id=Str::random(30);
    //         //     // dd($session_id);
    //         //     session()->put('session_id',$session_id);
    //         // }
    //         $current_item=array(
    //             'user_id'=>auth()->user()->id,
    //             'id'=>$this->product->id,
    //             // 'session_id'=>$session_id,
    //             'title'=>$this->product->title,
    //             'summary'=>$this->product->summary,
    //             'link'=>route('product-detail',$this->product->slug),
    //             'price'=>$this->product->price,
    //             'photo'=>$this->product->photo,
    //         );
            
    //         $price=$this->product->price;
    //         if($this->product->discount){
    //             $price=($price-($price*$this->product->discount)/100);
    //         }
    //         $current_item['price']=$price;

    //         $cart=session('cart') ? session('cart') : null;

    //         if($cart){
    //             // if anyone alreay order products
    //             $index=null;
    //             foreach($cart as $key=>$value){
    //                 if($value['id']==$this->product->id){
    //                     $index=$key;
    //                 break;
    //                 }
    //             }
    //             if($index!==null){
    //                 $cart[$index]['quantity']=$qty;
    //                 $cart[$index]['amount']=ceil($qty*$price);
    //                 if($cart[$index]['quantity']<=0){
    //                     unset($cart[$index]);
    //                 }
    //             }
    //             else{
    //                 $current_item['quantity']=$qty;
    //                 $current_item['amount']=ceil($qty*$price);
    //                 $cart[]=$current_item;
    //             }
    //         }
    //         else{
    //             $current_item['quantity']=$qty;
    //             $current_item['amount']=ceil($qty*$price);
    //             $cart[]=$current_item;
    //         }

    //         session()->put('cart',$cart);
    //         return response(['status'=>true,'msg'=>'Cart successfully updated','data'=>$cart]);
    //     }
    //     else{
    //         return response(['status'=>false,'msg'=>'You need to login first','data'=>null]);
    //     }
    // }

    // public function removeCart(Request $request){
    //     $index=$request->index;
    //     // return $index;
    //     $cart=session('cart');
    //     unset($cart[$index]);
    //     session()->put('cart',$cart);
    //     return redirect()->back()->with('success','Successfully remove item');
    // }

    public function checkout(Request $request){
        // $cart=session('cart');
        // $cart_index=\Str::random(10);
        // $sub_total=0;
        // foreach($cart as $cart_item){
        //     $sub_total+=$cart_item['amount'];
        //     $data=array(
        //         'cart_id'=>$cart_index,
        //         'user_id'=>$request->user()->id,
        //         'product_id'=>$cart_item['id'],
        //         'quantity'=>$cart_item['quantity'],
        //         'amount'=>$cart_item['amount'],
        //         'status'=>'new',
        //         'price'=>$cart_item['price'],
        //     );

        //     $cart=new Cart();
        //     $cart->fill($data);
        //     $cart->save();
        // }
        return view('frontend.pages.checkout');
    }
}
