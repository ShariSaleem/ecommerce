<?php
use App\Models\Message;
use App\Models\Category;
use App\Models\PostTag;
use App\Models\PostCategory;
use App\Models\Order;
use App\Models\Wishlist;
use App\Models\Shipping;
use App\Models\Cart;
// use Auth;
class Helper{
    public static function messageList()
    {
        return Message::whereNull('read_at')->orderBy('created_at', 'desc')->get();
    } 
    public static function getAllCategory(){
        $category=new Category();
        $menu=$category->getAllParentWithChild();
        return $menu;
    } 
    
    public static function getHeaderCategory(){
        $category = new Category();
        // dd($category);
        $menu=$category->getAllParentWithChild();

        if($menu){
            ?>
            
            <li>
            <a href="javascript:void(0);">Category<i class="ti-angle-down"></i></a>
                <ul class="dropdown border-0 shadow">
                <?php
                    foreach($menu as $cat_info){
                        if($cat_info->child_cat->count()>0){
                            ?>
                            <li><a href="<?php echo route('product-cat',$cat_info->slug); ?>"><?php echo $cat_info->title; ?></a>
                                <ul class="dropdown sub-dropdown border-0 shadow">
                                    <?php
                                    foreach($cat_info->child_cat as $sub_menu){
                                        ?>
                                        <li><a href="<?php echo route('product-sub-cat',[$cat_info->slug,$sub_menu->slug]); ?>"><?php echo $sub_menu->title; ?></a></li>
                                        <?php
                                    }
                                    ?>
                                </ul>
                            </li>
                            <?php
                        }
                        else{
                            ?>
                                <li><a href="<?php echo route('product-cat',$cat_info->slug);?>"><?php echo $cat_info->title; ?></a></li>
                            <?php
                        }
                    }
                    ?>
                </ul>
            </li>
        <?php
        }
    }

    public static function productCategoryList($option='all'){
        if($option='all'){
            return Category::orderBy('id','DESC')->get();
        }
        return Category::has('products')->orderBy('id','DESC')->get();
    }

    public static function postTagList($option='all'){
        if($option='all'){
            return PostTag::orderBy('id','desc')->get();
        }
        return PostTag::has('posts')->orderBy('id','desc')->get();
    }

    public static function postCategoryList($option="all"){
        if($option='all'){
            return PostCategory::orderBy('id','DESC')->get();
        }
        return PostCategory::has('posts')->orderBy('id','DESC')->get();
    }
    // Cart Count
    public static function cartCount($user_id=''){
        if(Auth::check()){
            if($user_id=="") $user_id=auth()->user()->id;
            return Cart::where('user_id',$user_id)->where('order_id',null)->sum('quantity');
        }

        $cart = session('cart', []);
        $count = 0;
        foreach ($cart as $item) {
            $count += (int) ($item['quantity'] ?? 0);
        }
        return $count;
    }
    // relationship cart with product
    public function product(){
        return $this->hasOne('App\Models\Product','id','product_id');
    }

    public static function getAllProductFromCart($user_id=''){
        if(Auth::check()){
            if($user_id=="") $user_id=auth()->user()->id;
            return Cart::with('product')->where('user_id',$user_id)->where('order_id',null)->get();
        }

        // guest cart from session
        return session('cart', []);
    }
    // Total amount cart
    public static function totalCartPrice($user_id=''){
        if(Auth::check()){
            if($user_id=="") $user_id=auth()->user()->id;
            return Cart::where('user_id',$user_id)->where('order_id',null)->sum('amount');
        }

        $cart = session('cart', []);
        $total = 0;
        foreach ($cart as $item) {
            $total += (float) ($item['amount'] ?? 0);
        }
        return $total;
    }
    // Wishlist Count
    public static function wishlistCount($user_id=''){
       
        if(Auth::check()){
            if($user_id=="") $user_id=auth()->user()->id;
            return Wishlist::where('user_id',$user_id)->where('cart_id',null)->sum('quantity');
        }
        else{
            return 0;
        }
    }
    public static function getAllProductFromWishlist($user_id=''){
        if(Auth::check()){
            if($user_id=="") $user_id=auth()->user()->id;
            return Wishlist::with('product')->where('user_id',$user_id)->where('cart_id',null)->get();
        }
        else{
            return 0;
        }
    }
    public static function totalWishlistPrice($user_id=''){
        if(Auth::check()){
            if($user_id=="") $user_id=auth()->user()->id;
            return Wishlist::where('user_id',$user_id)->where('cart_id',null)->sum('amount');
        }
        else{
            return 0;
        }
    }

    // Total price with shipping and coupon
    public static function grandPrice($id,$user_id=null){
        $order=Order::find($id);
        if($order){
            $shipping_price = (float) ($order->delivery_charge ?? 0);
            if ($shipping_price === 0) {
                $shipping_price = (float) config('shop.shipping', 0);
            }
            $order_price = self::totalCartPrice($user_id ?: ($order->user_id ?? null));
            return number_format((float)($order_price + $shipping_price),2,'.','');
        }else{
            return 0;
        }
    }


    // Admin home
    public static function earningPerMonth(){
        $month_data=Order::where('status','delivered')->get();
        // return $month_data;
        $price=0;
        foreach($month_data as $data){
            $price = $data->cart_info->sum('price');
        }
        return number_format((float)($price),2,'.','');
    }

    public static function shipping(){
        return Shipping::orderBy('id','DESC')->get();
    }

    public static function currency($amount)
    {
        $symbol = config('shop.currency', 'Rs');
        return $symbol . ' ' . number_format((float) $amount, 2, '.', '');
    }

    public static function shopPhone($raw = false)
    {
        $key = $raw ? 'phone_raw' : 'phone';
        $value = config('shop.' . $key);
        if (!$raw) {
            return $value;
        }
        return preg_replace('/\D+/', '', (string) $value);
    }

    public static function shopWhatsapp($raw = false)
    {
        $key = $raw ? 'whatsapp_raw' : 'whatsapp';
        $value = config('shop.' . $key);
        if ($raw) {
            return preg_replace('/\D+/', '', (string) $value);
        }
        return $value;
    }

    public static function shopAddress()
    {
        return config('shop.address', 'Kallar Syedan, Rawalpindi');
    }

    public static function shopMapQuery()
    {
        return config('shop.map_query', 'Kallar Syedan, Rawalpindi');
    }

    public static function shopMapEmbedUrl()
    {
        $query = urlencode(self::shopMapQuery());
        return 'https://www.google.com/maps?q=' . $query . '&output=embed';
    }

    public static function shopMapDirectionsUrl()
    {
        $query = urlencode(self::shopMapQuery());
        return 'https://www.google.com/maps/dir/?api=1&destination=' . $query;
    }

    public static function whatsappLink($message, $phoneRaw = null)
    {
        $phone = $phoneRaw ?: self::shopWhatsapp(true);
        return 'https://wa.me/' . $phone . '?text=' . urlencode($message);
    }

    public static function telLink($phone = null)
    {
        $raw = preg_replace('/\D+/', '', (string) ($phone ?: self::shopPhone()));
        return 'tel:' . $raw;
    }
}

?>