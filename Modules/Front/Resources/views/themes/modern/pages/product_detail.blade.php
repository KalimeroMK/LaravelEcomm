@extends($themePath . '.layouts.master')

@section('title', $product_detail->title ?? 'Product Detail')

@section('content')
{{-- Breadcrumb --}}
@include($themePath . '.layouts.breadcrumbs', ['title' => 'Product Details'])

<section class="main-container">
    <div class="container">
        <div class="row">
            {{-- Product Gallery --}}
            <div class="col-md-6">
                <div class="product-gallery-container">
                    @php
                        $mediaItems = $product_detail->getMedia('product');
                    @endphp
                    @if($mediaItems->count())
                        <div id="product-carousel" class="carousel slide" data-ride="carousel">
                            <div class="carousel-inner">
                                @foreach($mediaItems as $key => $media)
                                <div class="item {{ $key == 0 ? 'active' : '' }}">
                                    <img src="{{ $media->getUrl() }}" alt="{{ $product_detail->title }}" class="img-responsive">
                                </div>
                                @endforeach
                            </div>
                            @if($mediaItems->count() > 1)
                            <a class="left carousel-control" href="#product-carousel" data-slide="prev">
                                <span class="fa fa-chevron-left"></span>
                            </a>
                            <a class="right carousel-control" href="#product-carousel" data-slide="next">
                                <span class="fa fa-chevron-right"></span>
                            </a>
                            @endif
                        </div>
                    @else
                        <img src="{{ $product_detail->imageUrl }}" class="img-responsive" alt="{{ $product_detail->title }}">
                    @endif
                </div>
            </div>

            {{-- Product Info --}}
            <div class="col-md-6">
                <div class="product-details">
                    <h2>{{ $product_detail->title }}</h2>
                    
                    {{-- Rating --}}
                    @php
                        $rate = ceil($product_detail->getReview->avg('rate'));
                        $reviewCount = $product_detail->getReview->count();
                    @endphp
                    <div class="rating mb-20">
                        @for($i = 1; $i <= 5; $i++)
                            <i class="fa fa-star{{ $rate >= $i ? '' : '-o' }} text-default"></i>
                        @endfor
                        <span class="ml-10">({{ $reviewCount }} reviews)</span>
                    </div>

                    {{-- Price --}}
                    @php
                        $price = $product_detail->price;
                        $discount = $product_detail->discount ?? 0;
                        $specialPrice = $product_detail->special_price ?? null;
                        $finalPrice = $specialPrice ? $specialPrice : ($price - (($price * $discount) / 100));
                    @endphp
                    <h3 class="price">
                        <span class="text-default">{{ currency($finalPrice) }}</span>
                        @if($finalPrice < $price)
                            <del class="text-muted ml-10">{{ currency($price) }}</del>
                            <span class="label label-danger">-{{ $discount }}%</span>
                        @endif
                    </h3>

                    {{-- Summary --}}
                    <p class="lead">{!! $product_detail->summary !!}</p>

                    {{-- Stock --}}
                    <p class="mb-20">
                        <strong>Availability:</strong>
                        @if($product_detail->stock > 0)
                            <span class="text-success"><i class="fa fa-check"></i> In Stock ({{ $product_detail->stock }})</span>
                        @else
                            <span class="text-danger"><i class="fa fa-times"></i> Out of Stock</span>
                        @endif
                    </p>

                    {{-- Categories --}}
                    <p class="mb-20">
                        <strong>Category:</strong>
                        @foreach($product_detail->categories as $category)
                            <a href="{{ route('front.product-cat', $category->slug) }}" class="label label-default">{{ $category->title }}</a>
                        @endforeach
                    </p>

                    {{-- Add to Cart Form --}}
                    <form action="{{ route('single-add-to-cart') }}" method="POST" class="mb-30">
                        @csrf
                        <input type="hidden" name="slug" value="{{ $product_detail->slug }}">
                        
                        <div class="form-group" style="display: flex; align-items: center;">
                            <label style="margin-right: 15px; margin-bottom: 0;">Quantity:</label>
                            {{-- One flex row: [-] [value] [+] --}}
                            <div class="quantity-selector" style="display: inline-flex; align-items: stretch;">
                                <button type="button" class="btn-number" data-type="minus" data-field="quantity"
                                        style="width: 40px; height: 40px; border: 1px solid #ddd; background: #f6f6f6; cursor: pointer;">
                                    <i class="fa fa-minus"></i>
                                </button>
                                <input type="text" name="quantity" class="input-number text-center" value="1" min="1" max="100"
                                       style="width: 56px; height: 40px; border: 1px solid #ddd; border-left: 0; border-right: 0; padding: 0; text-align: center; color: #555; background: #fff;">
                                <button type="button" class="btn-number" data-type="plus" data-field="quantity"
                                        style="width: 40px; height: 40px; border: 1px solid #ddd; background: #f6f6f6; cursor: pointer;">
                                    <i class="fa fa-plus"></i>
                                </button>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-default btn-lg btn-animated">
                            <i class="fa fa-shopping-cart"></i> Add to Cart
                        </button>
                        <a href="{{ route('add-to-wishlist', $product_detail->slug) }}" class="btn btn-default-transparent btn-lg btn-animated">
                            <i class="fa fa-heart-o"></i> Add to Wishlist
                        </a>
                    </form>

                    {{-- Share --}}
                    <div class="sharethis-inline-share-buttons"></div>
                </div>
            </div>
        </div>

        {{-- Product Tabs --}}
        <div class="row mt-50">
            <div class="col-md-12">
                <ul class="nav nav-tabs product-tabs">
                    <li class="active"><a href="#description">Description</a></li>
                    <li><a href="#reviews">Reviews ({{ $reviewCount }})</a></li>
                </ul>

                <div class="tab-content">
                    {{-- Description Tab --}}
                    <div id="description" class="tab-pane fade in active">
                        <div class="pv-30">
                            {!! $product_detail->description !!}
                        </div>
                    </div>

                    {{-- Reviews Tab --}}
                    <div id="reviews" class="tab-pane fade">
                        <div class="pv-30">
                            {{-- Add Review Form --}}
                            @auth
                            <h4>Add Your Review</h4>
                            <form method="POST" action="{{ route('product.review.store', $product_detail->slug) }}" class="mb-40">
                                @csrf
<x-honeypot />
                                <input type="hidden" name="product_id" value="{{ $product_detail->id }}">
                                
                                <div class="form-group">
                                    <label>Rating</label>
                                    <div class="rating-input">
                                        @for($i = 5; $i >= 1; $i--)
                                        <input type="radio" id="star{{ $i }}" name="rate" value="{{ $i }}" required>
                                        <label for="star{{ $i }}" class="fa fa-star"></label>
                                        @endfor
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label>Your Review</label>
                                    <textarea name="review" class="form-control" rows="5" required></textarea>
                                </div>

                                <button type="submit" class="btn btn-default">Submit Review</button>
                            </form>
                            @else
                            <p class="alert alert-info">
                                Please <a href="{{ route('login') }}">login</a> to add a review.
                            </p>
                            @endauth

                            {{-- Reviews List --}}
                            <h4>Customer Reviews</h4>
                            @forelse($product_detail->getReview as $review)
                            <div class="review-item mb-30 p-20 border-radius-3" style="background:#f9f9f9;">
                                <div class="row">
                                    <div class="col-md-2 text-center">
                                        <img loading="lazy" src="{{ $review->user?->getFirstMediaUrl('photo') ?: asset('backend/img/avatar.png') }}" 
                                             alt="{{ $review->user['name'] }}" 
                                             class="img-circle" 
                                             style="width:80px;height:80px;">
                                        <p class="mt-10"><strong>{{ $review->user['name'] }}</strong></p>
                                    </div>
                                    <div class="col-md-10">
                                        <div class="rating mb-10">
                                            @for($i = 1; $i <= 5; $i++)
                                                <i class="fa fa-star{{ $review->rate >= $i ? ' text-default' : '-o' }}"></i>
                                            @endfor
                                            <span class="text-muted ml-10">{{ $review->created_at->format('M d, Y') }}</span>
                                        </div>
                                        <p>{{ $review->review }}</p>
                                    </div>
                                </div>
                            </div>
                            @empty
                            <p class="text-muted">No reviews yet. Be the first to review this product!</p>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Related Products --}}
        @if(isset($related) && $related->count() > 0)
        <div class="row mt-50">
            <div class="col-md-12">
                <h3 class="mb-30">Related Products</h3>
            </div>
        </div>
        <div class="row">
            @foreach($related->take(4) as $product)
            <div class="col-md-3 col-sm-6">
                <div class="product-item mb-30">
                    <div class="product-item-img">
                        <a href="{{ route('front.product-detail', $product->slug) }}">
                            <img loading="lazy" src="{{ $product->imageUrl }}" alt="{{ $product->title }}" class="img-responsive">
                        </a>
                        @if($product->discount)
                        <span class="badge badge-danger">-{{ $product->discount }}%</span>
                        @endif
                    </div>
                    <div class="product-item-title">
                        <a href="{{ route('front.product-detail', $product->slug) }}">{{ $product->title }}</a>
                    </div>
                    <div class="product-item-price">
                        @php
                            $relatedPrice = $product->price - ($product->price * ($product->discount ?? 0) / 100);
                        @endphp
                        @if($product->discount)
                            <del class="text-muted">{{ currency($product->price) }}</del>
                        @endif
                        <span class="text-default">{{ currency($relatedPrice) }}</span>
                    </div>
                </div>
            </div>
            @endforeach
        </div>
        @endif
    </div>
</section>
@endsection

@push('styles')
<style>
.product-gallery-container { margin-bottom: 30px; }
.product-details h2 { margin-top: 0; }
.rating { font-size: 18px; }
.rating .fa { margin-right: 2px; }
.price { font-size: 32px; font-weight: 600; margin: 20px 0; }
.rating-input { display: flex; flex-direction: row-reverse; justify-content: flex-end; }
.rating-input input { display: none; }
.rating-input label { cursor: pointer; font-size: 24px; color: #ddd; margin-right: 5px; }
.rating-input label:hover, .rating-input label:hover ~ label, 
.rating-input input:checked ~ label { color: #FFD700; }
.product-item { transition: all 0.3s; }
.product-item:hover { transform: translateY(-5px); box-shadow: 0 5px 15px rgba(0,0,0,0.1); }
/* Quantity selector */
.quantity-selector .btn-number:hover { background: #e8e8e8 !important; }
.quantity-selector .input-number:focus { outline: none; }
/* Description / Reviews tabs */
.product-tabs { display: flex; gap: 6px; list-style: none; padding: 0; margin: 40px 0 0; border-bottom: 2px solid #eee; }
.product-tabs li a { display: inline-block; padding: 12px 24px; color: #666; font-weight: 600; text-decoration: none; border-bottom: 2px solid transparent; margin-bottom: -2px; }
.product-tabs li.active a { color: #2c2d3f; border-bottom-color: #F7941D; }
.product-tabs + .tab-content .tab-pane { display: none; }
.product-tabs + .tab-content .tab-pane.active { display: block; }

</style>
@endpush

@push('scripts')
<script>
$(document).ready(function() {
    // Description / Reviews tab switching (no bootstrap tab JS in this theme)
    $('.product-tabs a').click(function(e) {
        e.preventDefault();
        const target = $(this).attr('href');
        $('.product-tabs li').removeClass('active');
        $(this).parent().addClass('active');
        $('.product-tabs + .tab-content .tab-pane').removeClass('active');
        $(target).addClass('active');
    });

    // Quantity buttons
    $('.btn-number').click(function(e) {
        e.preventDefault();
        const type = $(this).attr('data-type');
        const input = $(this).closest('.quantity-selector').find('.input-number');
        let currentVal = parseInt(input.val()) || 1;
        
        if(type == 'minus') {
            if(currentVal > 1) input.val(currentVal - 1);
        } else {
            if(currentVal < 100) input.val(currentVal + 1);
        }
    });
});
</script>
@endpush
