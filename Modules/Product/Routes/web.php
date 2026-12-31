<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
 */

use Spatie\Honeypot\ProtectAgainstSpam;
use Modules\Product\Http\Controllers\DownloadController;
use Modules\Product\Http\Controllers\ProductComparisonController;
use Modules\Product\Http\Controllers\ProductController;
use Modules\Product\Http\Controllers\ProductImportExportController;
use Modules\Product\Http\Controllers\ProductReviewController;

Route::prefix('admin')->middleware(['auth'])->group(function (): void {
    Route::resource('products', ProductController::class)->except('show')->names([
        'index' => 'admin.products.index',
        'create' => 'admin.products.create',
        'store' => 'admin.products.store',
        'edit' => 'admin.products.edit',
        'update' => 'admin.products.update',
        'destroy' => 'admin.products.destroy',
    ]);
    Route::resource('reviews', ProductReviewController::class)->except('show', 'create');
    Route::delete(
        '/products/{modelId}/media/{mediaId}',
        [ProductController::class, 'deleteMedia']
    )->name('product.delete-media');
    /*
     * Excel import/export. ProductImportExportController does no authorization
     * of its own, and these endpoints allow bulk catalogue extraction and bulk
     * writes - so they are gated on the matching product permissions here.
     */
    // NB: `product-list` is deliberately NOT used here - customers hold it to
    // browse the catalogue. Bulk export is a back-office action.
    Route::get('products-export', [ProductImportExportController::class, 'export'])
        ->middleware('role_or_permission:admin|super-admin|product-update')
        ->name('product.export');
    Route::post('products-import', [ProductImportExportController::class, 'import'])
        ->middleware('role_or_permission:admin|super-admin|product-create')
        ->name('product.import');
    Route::get('products-import', [ProductImportExportController::class, 'index'])
        ->middleware('role_or_permission:admin|super-admin|product-create')
        ->name('export-import-product.index');
});

// Product Comparison
Route::prefix('products/compare')->group(function (): void {
    Route::post('add/{productId}', [ProductComparisonController::class, 'addToCompare'])->name('products.compare.add');
    Route::post(
        'remove/{productId}',
        [ProductComparisonController::class, 'removeFromCompare']
    )->name('products.compare.remove');
    Route::get('/', [ProductComparisonController::class, 'showComparison'])->name('products.compare.show');
});

Route::post('reviews/{slug}', [ProductReviewController::class, 'store'])
    ->middleware(['throttle:public-form', ProtectAgainstSpam::class])
    ->name('product.review.store');
Route::post(
    'generate-description',
    [ProductController::class, 'generateDescription']
)->middleware(['auth', 'role_or_permission:admin|super-admin|product-create'])->name('products.generate-description');

// Configurable Product Routes
Route::prefix('admin/products')->middleware(['auth'])->group(function (): void {
    Route::post('{product}/variants/generate', [ProductController::class, 'generateVariants'])
        ->name('admin.products.variants.generate');
    Route::put('{product}/variants', [ProductController::class, 'updateVariants'])
        ->name('admin.products.variants.update');
    Route::delete('{product}/variants', [ProductController::class, 'deleteVariants'])
        ->name('admin.products.variants.delete');
    Route::post('{product}/variant-by-attributes', [ProductController::class, 'getVariantByAttributes'])
        ->name('admin.products.variant.by-attributes');
});

// Downloadable Product Routes
Route::middleware(['auth'])->group(function (): void {
    Route::get('downloads', [DownloadController::class, 'history'])->name('product.downloads.history');
    Route::get('downloads/{download}/{order}', [DownloadController::class, 'download'])
        ->name('product.download');
    Route::get('order/{order}/downloads', [DownloadController::class, 'orderDownloads'])
        ->name('product.order.downloads');
});
