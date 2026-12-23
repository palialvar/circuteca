<?php

use App\Http\Controllers\ActivityController;
use App\Http\Controllers\BookRequestController;
use App\Http\Controllers\BookSearchController;
use App\Http\Controllers\CircleController;
use App\Http\Controllers\CircleRequestSummaryController;
use App\Http\Controllers\CircleProfileController;
use App\Http\Controllers\CircleWishlistController;
use App\Http\Controllers\CirculationController;
use App\Http\Controllers\FriendshipController;
use App\Http\Controllers\LibraryController;
use App\Http\Controllers\LibraryCoverController;
use App\Http\Controllers\LibrarySynopsisController;
use App\Http\Controllers\LibraryMetadataController;
use App\Http\Controllers\CircleBookController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\LogoutController;
use App\Http\Controllers\ManualBookController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfilePhotoController;
use App\Http\Controllers\ProfileUpdateController;
use App\Http\Controllers\PublicGiftController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\SessionController;
use App\Http\Controllers\UserSearchController;
use App\Http\Controllers\WishlistController;
use App\Http\Controllers\ConversationController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\PushSubscriptionController;
use Illuminate\Support\Facades\Route;

require __DIR__.'/admin.php';
require __DIR__.'/community.php';

Route::get('/', function () {
    return response()->json([
        'application' => 'Circuteca',
        'message' => 'El backend de Circuteca está en funcionamiento.',
    ]);
})->name('home');

Route::prefix('api')->name('api.')->group(function () {
    Route::get('/me', [SessionController::class, 'me'])
        ->name('session');

    Route::get('/public/gifts', [PublicGiftController::class, 'index'])
        ->middleware('throttle:60,1,api.public.gifts.index:')
        ->name('public.gifts.index');

    Route::get('/public/gifts/{libraryItem}', [PublicGiftController::class, 'show'])
        ->whereNumber('libraryItem')
        ->middleware('throttle:60,1,api.public.gifts.show:')
        ->name('public.gifts.show');

    Route::middleware(['guest', 'throttle:6,1,api.authentication:'])->group(function () {
        Route::post('/register', [RegisterController::class, 'register'])
            ->name('register');

        Route::post('/login', [LoginController::class, 'login'])
            ->name('login');
    });

    Route::middleware('guest')->group(function () {
        Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])
            ->middleware('throttle:3,1,api.password.email:')
            ->name('password.email');

        Route::post('/reset-password', [PasswordResetController::class, 'reset'])
            ->middleware('throttle:6,1,api.password.update:')
            ->name('password.update');
    });

    Route::middleware('auth')->group(function () {
        Route::get('/push/config', [PushSubscriptionController::class, 'configuration'])->name('push.config');
        Route::post('/push/subscriptions/status', [PushSubscriptionController::class, 'status'])
            ->middleware('throttle:30,1,api.push.status:')->name('push.status');
        Route::post('/push/subscriptions', [PushSubscriptionController::class, 'store'])
            ->middleware('throttle:10,1,api.push.store:')->name('push.store');
        Route::delete('/push/subscriptions', [PushSubscriptionController::class, 'destroy'])
            ->middleware('throttle:10,1,api.push.destroy:')->name('push.destroy');
        Route::get('/conversations', [ConversationController::class, 'index'])
            ->middleware('throttle:60,1,api.conversations.index:')->name('conversations.index');
        Route::get('/conversations/unread-summary', [ConversationController::class, 'unread'])
            ->middleware('throttle:60,1,api.conversations.unread:')->name('conversations.unread');
        Route::post('/conversations/support', [ConversationController::class, 'support'])
            ->middleware('throttle:20,1,api.conversations.support:')->name('conversations.support');
        Route::post('/conversations/{conversation}/read', [ConversationController::class, 'read'])
            ->whereNumber('conversation')->middleware('throttle:60,1,api.conversations.read:')->name('conversations.read');
        Route::post('/conversations', [ConversationController::class, 'store'])
            ->middleware('throttle:20,1,api.conversations.store:')->name('conversations.store');
        Route::get('/messages/{message}/image', [MessageController::class, 'image'])
            ->whereNumber('message')->name('messages.image');
        Route::get('/conversations/{conversation}/messages', [MessageController::class, 'index'])
            ->whereNumber('conversation')->middleware('throttle:60,1,api.messages.index:')->name('messages.index');
        Route::post('/conversations/{conversation}/messages', [MessageController::class, 'store'])
            ->whereNumber('conversation')->middleware('throttle:30,1,api.messages.store:')->name('messages.store');

        Route::post('/logout', [LogoutController::class, 'logout'])
            ->name('logout');

        Route::get('/profile', [ProfileController::class, 'show'])
            ->middleware('throttle:60,1,api.profile.show:')
            ->name('profile.show');

        Route::post('/profile', [ProfileUpdateController::class, 'update'])
            ->middleware('throttle:10,1,api.profile.update:')
            ->name('profile.update');

        Route::get('/profile/photo', [ProfilePhotoController::class, 'show'])
            ->middleware('throttle:60,1,api.profile.photo:')
            ->name('profile.photo');

        Route::get('/profile/activities', [ActivityController::class, 'index'])
            ->middleware('throttle:60,1,api.profile.activities:')
            ->name('profile.activities');

        Route::get('/books/search', [BookSearchController::class, 'search'])
            ->middleware('throttle:30,1,api.books.search:')
            ->name('books.search');

        Route::get('/library', [LibraryController::class, 'index'])
            ->name('library.index');

        Route::post('/library', [LibraryController::class, 'store'])
            ->middleware('throttle:20,1,api.library.store:')
            ->name('library.store');

        Route::post('/library/manual', [ManualBookController::class, 'store'])
            ->middleware('throttle:20,1,api.library.manual.store:')
            ->name('library.manual.store');

        Route::get('/library/{libraryItem}', [LibraryController::class, 'show'])
            ->whereNumber('libraryItem')
            ->middleware('throttle:60,1,api.library.show:')
            ->name('library.show');

        Route::patch('/library/{libraryItem}', [LibraryController::class, 'update'])
            ->whereNumber('libraryItem')
            ->name('library.update');
        Route::post('/library/{libraryItem}/cover', [LibraryCoverController::class, 'update'])
            ->whereNumber('libraryItem')
            ->middleware('throttle:20,1,api.library.cover:')
            ->name('library.cover');
        Route::patch('/library/{libraryItem}/synopsis', [LibrarySynopsisController::class, 'update'])
            ->whereNumber('libraryItem')
            ->middleware('throttle:20,1,api.library.synopsis:')
            ->name('library.synopsis');
        Route::patch('/library/{libraryItem}/metadata', [LibraryMetadataController::class, 'update'])
            ->whereNumber('libraryItem')
            ->middleware('throttle:20,1,api.library.metadata:')
            ->name('library.metadata');

        Route::delete('/library/{libraryItem}', [LibraryController::class, 'destroy'])
            ->whereNumber('libraryItem')
            ->name('library.destroy');

        Route::get('/library/{libraryItem}/circulations', [CirculationController::class, 'index'])
            ->whereNumber('libraryItem')
            ->middleware('throttle:60,1,api.circulations.index:')
            ->name('circulations.index');

        Route::post('/library/{libraryItem}/circulations', [CirculationController::class, 'store'])
            ->whereNumber('libraryItem')
            ->middleware('throttle:20,1,api.circulations.store:')
            ->name('circulations.store');

        Route::patch('/circulations/{circulation}/recipient', [CirculationController::class, 'updateRecipient'])
            ->whereNumber('circulation')
            ->middleware('throttle:20,1,api.circulations.recipient:')
            ->name('circulations.recipient');

        Route::patch('/circulations/{circulation}/complete', [CirculationController::class, 'complete'])
            ->whereNumber('circulation')
            ->middleware('throttle:20,1,api.circulations.complete:')
            ->name('circulations.complete');

        Route::get('/wishlist', [WishlistController::class, 'index'])
            ->name('wishlist.index');

        Route::post('/wishlist', [WishlistController::class, 'store'])
            ->middleware('throttle:20,1,api.wishlist.store:')
            ->name('wishlist.store');

        Route::delete('/wishlist/{wishlistItem}', [WishlistController::class, 'destroy'])
            ->whereNumber('wishlistItem')
            ->name('wishlist.destroy');

        Route::get('/users/search', [UserSearchController::class, 'search'])
            ->middleware('throttle:30,1,api.users.search:')
            ->name('users.search');

        Route::get('/friendships', [FriendshipController::class, 'index'])
            ->middleware('throttle:60,1,api.friendships.index:')
            ->name('friendships.index');

        Route::post('/friendships', [FriendshipController::class, 'store'])
            ->middleware('throttle:10,1,api.friendships.store:')
            ->name('friendships.store');

        Route::patch('/friendships/{friendship}/accept', [FriendshipController::class, 'accept'])
            ->whereNumber('friendship')
            ->middleware('throttle:20,1,api.friendships.accept:')
            ->name('friendships.accept');

        Route::patch('/friendships/{friendship}/reject', [FriendshipController::class, 'reject'])
            ->whereNumber('friendship')
            ->middleware('throttle:20,1,api.friendships.reject:')
            ->name('friendships.reject');

        Route::get('/circle', [CircleController::class, 'index'])
            ->middleware('throttle:60,1,api.circle.index:')
            ->name('circle.index');

        Route::get('/circle/requests-summary', [CircleRequestSummaryController::class, 'show'])
            ->middleware('throttle:60,1,api.circle.requests-summary:')
            ->name('circle.requests-summary');

        Route::get('/book-requests', [BookRequestController::class, 'index'])
            ->middleware('throttle:60,1,api.book-requests.index:')
            ->name('book-requests.index');

        Route::post('/library/{libraryItem}/requests', [BookRequestController::class, 'store'])
            ->whereNumber('libraryItem')
            ->middleware('throttle:20,1,api.book-requests.store:')
            ->name('book-requests.store');

        Route::patch('/book-requests/{bookRequest}', [BookRequestController::class, 'update'])
            ->whereNumber('bookRequest')
            ->middleware('throttle:20,1,api.book-requests.update:')
            ->name('book-requests.update');

        Route::post('/book-requests/{bookRequest}/deliver', [BookRequestController::class, 'deliver'])
            ->whereNumber('bookRequest')
            ->middleware('throttle:20,1,api.book-requests.deliver:')
            ->name('book-requests.deliver');

        Route::get('/circle/{user}/profile', [CircleProfileController::class, 'show'])
            ->whereNumber('user')
            ->middleware('throttle:60,1,api.circle.profile:')
            ->name('circle.profile');

        Route::get('/circle/{user}/photo', [CircleProfileController::class, 'photo'])
            ->whereNumber('user')
            ->middleware('throttle:60,1,api.circle.photo:')
            ->name('circle.photo');

        Route::get('/circle/{user}/wishlist', [CircleWishlistController::class, 'index'])
            ->whereNumber('user')
            ->middleware('throttle:60,1,api.circle.wishlist:')
            ->name('circle.wishlist');

        Route::get('/circle/{user}/books', [CircleController::class, 'books'])
            ->whereNumber('user')
            ->middleware('throttle:60,1,api.circle.books:')
            ->name('circle.books');
        Route::get('/circle/{user}/books/{libraryItem}', [CircleBookController::class, 'show'])
            ->whereNumber(['user', 'libraryItem'])
            ->middleware('throttle:60,1,api.circle.book:')
            ->name('circle.book');
    });
});
