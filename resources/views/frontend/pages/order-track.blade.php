@extends('frontend.layouts.master')

@section('title','E-SHOP || Order Track Page')

@section('main-content')
    <!-- Breadcrumbs -->
    <div class="breadcrumbs">
        <div class="container">
            <div class="row">
                <div class="col-12">
                    <div class="bread-inner">
                        <ul class="bread-list">
                            <li><a href="{{route('home')}}">Home<i class="ti-arrow-right"></i></a></li>
                            <li class="active"><a href="javascript:void(0);">Order Track</a></li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- End Breadcrumbs -->
<section class="tracking_box_area section_gap py-5">
    <div class="container">
        <div class="tracking_box_inner">
            <p>To track your order please enter your Order ID in the box below and press the "Track" button. This was given
                to you on your receipt and in the confirmation email you should have received.</p>

            <form id="order-track-form" class="row tracking_form my-4" action="{{ route('product.track.order') }}" method="post" novalidate="novalidate">
                @csrf
                <div class="col-md-8 form-group">
                    <input type="text" id="order-track-number" class="form-control p-2" name="order_number" placeholder="Enter your order number" value="{{ old('order_number') }}" autocomplete="off">
                    <span class="text-danger d-none" id="order-track-error"></span>
                </div>
                <div class="col-md-8 form-group">
                    <button type="submit" id="order-track-submit" value="submit" class="btn submit_btn">
                        <span id="order-track-spinner" class="d-none"><i class="fa fa-spinner fa-spin"></i></span>
                        <span id="order-track-label">Track Order</span>
                    </button>
                </div>
            </form>

            <div id="order-track-result" class="d-none mt-4"></div>
        </div>
    </div>
</section>
@endsection

@push('scripts')
<script>
(function ($) {
    'use strict';

    var $form    = $('#order-track-form');
    var $input   = $('#order-track-number');
    var $submit  = $('#order-track-submit');
    var $label   = $('#order-track-label');
    var $spinner = $('#order-track-spinner');
    var $error   = $('#order-track-error');
    var $result  = $('#order-track-result');

    function escapeHtml(str) {
        if (str === undefined || str === null) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function setLoading(loading) {
        $submit.prop('disabled', loading);
        if (loading) {
            $spinner.removeClass('d-none');
            $label.text('Tracking…');
        } else {
            $spinner.addClass('d-none');
            $label.text('Track Order');
        }
    }

    function showError(message) {
        $error.text(message).removeClass('d-none');
    }

    function clearError() {
        $error.text('').addClass('d-none');
    }

    function statusBadge(status) {
        var map = {
            'new'      : { class: 'badge-primary',   label: 'New' },
            'process'  : { class: 'badge-warning',   label: 'Processing' },
            'delivered': { class: 'badge-success',   label: 'Delivered' },
            'cancel'   : { class: 'badge-danger',    label: 'Cancelled' }
        };
        var entry = map[status] || { class: 'badge-secondary', label: status };
        return '<span class="badge ' + entry.class + ' p-2">' + escapeHtml(entry.label) + '</span>';
    }

    function renderSuccess(data) {
        var order = data.order || {};
        var alertClass = data.level === 'error' ? 'alert-danger' : 'alert-success';
        var html = ''
            + '<div class="alert ' + alertClass + ' text-center">'
            +     escapeHtml(data.message || '')
            + '</div>'
            + '<div class="card shadow-sm">'
            +     '<div class="card-body">'
            +         '<h4 class="mb-3">Order ' + escapeHtml(order.order_number || '') + '</h4>'
            +         '<div class="mb-3">' + statusBadge(order.status) + '</div>'
            +         '<table class="table table-sm mb-0">'
            +             '<tbody>'
            +                 '<tr><th>Placed on</th><td>' + escapeHtml(order.placed_at || '—') + '</td></tr>'
            +                 '<tr><th>Name</th><td>' + escapeHtml(order.name || '—') + '</td></tr>'
            +                 '<tr><th>Email</th><td>' + escapeHtml(order.email || '—') + '</td></tr>'
            +                 '<tr><th>Phone</th><td>' + escapeHtml(order.phone || '—') + '</td></tr>'
            +                 '<tr><th>Payment</th><td>' + escapeHtml(order.payment || '—') + ' (' + escapeHtml(order.payment_status || '—') + ')</td></tr>'
            +                 '<tr><th>Total</th><td><strong>' + escapeHtml(order.total || '—') + '</strong></td></tr>'
            +             '</tbody>'
            +         '</table>'
            +     '</div>'
            + '</div>';
        $result.html(html).removeClass('d-none');
    }

    function renderError(message) {
        $result.html(
            '<div class="alert alert-danger text-center">' + escapeHtml(message) + '</div>'
        ).removeClass('d-none');
    }

    $form.on('submit', function (e) {
        e.preventDefault();
        clearError();

        var value = ($input.val() || '').trim();
        if (!value) {
            showError('Please enter an order number.');
            $input.focus();
            return;
        }

        setLoading(true);

        $.ajax({
            url: $form.attr('action'),
            method: 'POST',
            data: { _token: $('meta[name="csrf-token"]').attr('content'), order_number: value },
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
        })
        .done(function (data) {
            if (data && data.ok) {
                renderSuccess(data);
            } else {
                renderError((data && data.error) || 'Unable to find that order.');
            }
        })
        .fail(function (xhr) {
            var msg = 'Unable to track the order right now. Please try again.';
            if (xhr && xhr.responseJSON && xhr.responseJSON.error) {
                msg = xhr.responseJSON.error;
            } else if (xhr && xhr.responseJSON && xhr.responseJSON.message) {
                msg = xhr.responseJSON.message;
            } else if (xhr && xhr.status === 422 && xhr.responseJSON && xhr.responseJSON.errors) {
                var first = Object.values(xhr.responseJSON.errors)[0];
                if (first && first.length) {
                    msg = first[0];
                }
            }
            renderError(msg);
        })
        .always(function () {
            setLoading(false);
        });
    });
})(jQuery);
</script>
@endpush
