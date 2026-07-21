@if(session('success'))
    <div class="alert alert-success alert-dismissable fade show text-center">
        <button class="close" data-dismiss="alert" aria-label="Close">×</button>
        {{session('success')}}
        @if(session('whatsapp_link'))
            <div class="mt-2">
                <a href="{{ session('whatsapp_link') }}" target="_blank" rel="noopener" class="btn btn-sm btn-success">
                    <i class="fa fa-whatsapp"></i> Confirm on WhatsApp
                </a>
            </div>
        @endif
    </div>
@endif


@if(session('error'))
    <div class="alert alert-danger alert-dismissable fade show text-center">
        <button class="close" data-dismiss="alert" aria-label="Close">×</button>
        {{session('error')}}
    </div>
@endif