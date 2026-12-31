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

use Illuminate\Support\Facades\Route;
use Modules\Post\Http\Controllers\PostCommentController;
use Modules\Post\Http\Controllers\PostController;
use Spatie\Honeypot\ProtectAgainstSpam;

Route::prefix('admin')->middleware(['auth'])->group(function (): void {
    Route::resource('posts', PostController::class)->except('show');
    Route::delete(
        'posts/{modelId}/media/{mediaId}',
        [PostController::class, 'deleteMedia']
    )->name('posts.delete-media');
    /* Excel import export */
    Route::get('post/export', [PostController::class, 'export'])->name('posts.export');
    Route::post('post/import', [PostController::class, 'import'])->name('posts.import');
    Route::post('ckeditor/upload', [PostController::class, 'upload'])->name('ckeditor.image-upload');
    Route::resource('comments', PostCommentController::class)->except('create');
});
Route::post('comments/{slug}', [PostCommentController::class, 'store'])
    ->middleware(['throttle:public-form', ProtectAgainstSpam::class])
    ->name('post-comment.store');
