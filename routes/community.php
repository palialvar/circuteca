<?php

use App\Http\Controllers\CommunityController;
use App\Http\Middleware\EnsureSubscriber;
use Illuminate\Support\Facades\Route;

Route::prefix('api/community')->name('api.community.')
    ->middleware(['auth', EnsureSubscriber::class])->group(function (): void {
        Route::get('/posts', [CommunityController::class, 'index'])->name('posts.index');
        Route::post('/posts', [CommunityController::class, 'store'])->middleware('throttle:10,1,community.posts:')->name('posts.store');
        Route::delete('/posts/{post}', [CommunityController::class, 'destroy'])->whereNumber('post')->name('posts.destroy');
        Route::get('/posts/{post}/image', [CommunityController::class, 'image'])->whereNumber('post')->name('posts.image');
        Route::get('/posts/{post}/comments', [CommunityController::class, 'comments'])->whereNumber('post')->name('comments.index');
        Route::post('/posts/{post}/comments', [CommunityController::class, 'comment'])->whereNumber('post')->middleware('throttle:30,1,community.comments:')->name('comments.store');
        Route::delete('/comments/{comment}', [CommunityController::class, 'destroyComment'])->whereNumber('comment')->name('comments.destroy');
        Route::get('/users/{user}/photo', [CommunityController::class, 'photo'])->whereNumber('user')->name('photo');
    });
