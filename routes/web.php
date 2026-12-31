<?php

use App\Http\Controllers\Public\AnnouncementController;
use App\Http\Controllers\Public\CalendarSubscriptionController;
use App\Http\Controllers\Public\CommentPhotoController;
use App\Http\Controllers\Public\EventController;
use App\Http\Controllers\Public\ExchangeController;
use App\Http\Controllers\Public\GroupController;
use App\Http\Controllers\Public\HomeController;
use App\Http\Controllers\Public\LocationController;
use App\Http\Controllers\Public\MemberPhotoController;
use App\Http\Controllers\Public\MessageController;
use App\Http\Controllers\Public\NotificationController;
use App\Http\Controllers\Public\PageController;
use App\Http\Controllers\Public\PostController;
use App\Http\Controllers\Public\PushController;
use App\Http\Controllers\Public\ResourceController;
use App\Http\Controllers\Public\SearchController;
use App\Http\Controllers\Public\SignInController;
use App\Http\Controllers\Webhooks\ResendController;
use App\Models\Post;
use App\Support\Impersonation;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('/events', [EventController::class, 'index'])->name('events.index');
Route::get('/events/past', [EventController::class, 'index'])->name('events.past');
Route::get('/events/feed/{token}.ics', [CalendarSubscriptionController::class, 'feed'])->name('events.feed');
// The address only works for people with a verified email.
Route::middleware(['auth', 'verified:filament.member.auth.email-verification.prompt'])->group(function () {
    Route::get('/events/subscribe', [CalendarSubscriptionController::class, 'show'])->name('events.subscribe');
    Route::post('/events/subscribe', [CalendarSubscriptionController::class, 'replace']);
});
Route::get('/events/{event}', [EventController::class, 'show'])->name('events.show');
Route::get('/events/{event}/calendar.ics', [EventController::class, 'calendar'])->name('events.calendar');

Route::get('/locations/{location}', [LocationController::class, 'show'])->name('locations.show');

Route::get('/news', [AnnouncementController::class, 'index'])->name('news.index');
Route::get('/news/{announcement}', [AnnouncementController::class, 'show'])->name('news.show');

Route::get('/resources', [ResourceController::class, 'index'])->name('resources.index');
Route::get('/resources/{resource}', [ResourceController::class, 'show'])->middleware('feature:conversations')->name('resources.show');
Route::get('/resources/{resource}/file', [ResourceController::class, 'file'])->name('resources.file');

Route::get('/sign-in', [SignInController::class, 'start'])->name('sign-in');
// Not /join: communities use that for a page of their own.
Route::get('/sign-in/new', [SignInController::class, 'start'])->name('join');
Route::middleware('throttle:20,1')->group(function () {
    Route::get('/sign-in/link', [SignInController::class, 'linkForm'])->name('sign-in.link');
    Route::post('/sign-in/link', [SignInController::class, 'sendLink']);
    Route::get('/sign-in/link/{token}', [SignInController::class, 'confirmLink'])->name('sign-in.link.use');
    Route::post('/sign-in/link/{token}', [SignInController::class, 'useLink']);
    Route::get('/sign-in/google', [SignInController::class, 'google'])->name('sign-in.google');
    Route::get('/sign-in/google/callback', [SignInController::class, 'googleCallback'])->name('sign-in.google.callback');
});

Route::middleware('auth')->group(function () {
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read', [NotificationController::class, 'readAll'])->name('notifications.read');
    Route::get('/notifications/open/{notification}', [NotificationController::class, 'open'])->name('notifications.open');
});

Route::middleware(['auth', 'feature:posts'])->group(function () {
    Route::get('/posts', [PostController::class, 'index'])->name('posts.index');
    Route::view('/posts/new', 'public.posts.edit', ['post' => null])->name('posts.create');
    Route::get('/posts/{post}/edit', fn (Post $post) => view('public.posts.edit', ['post' => $post]))->whereNumber('post')->name('posts.edit');
});

Route::middleware(['auth', 'feature:exchange'])->group(function () {
    Route::get('/exchange', [ExchangeController::class, 'index'])->name('exchange.index');
    Route::view('/exchange/new', 'public.posts.edit', ['post' => null, 'isExchange' => true])->name('exchange.create');
});

// Some are public. Visitors are asked to sign in for the others, also for numbers that do not exist.
Route::middleware('feature:posts')->missing(fn (Request $request) => $request->user() ? abort(404) : throw new AuthenticationException)->group(function () {
    Route::get('/posts/{post}', [PostController::class, 'show'])->whereNumber('post')->name('posts.show');
    Route::get('/posts/{post}/photos/{photo}', [PostController::class, 'photo'])->whereNumber(['post', 'photo'])->name('posts.photo');
});

Route::get('/search', SearchController::class)->middleware(['feature:search', 'throttle:60,1'])->name('search');

Route::get('/manifest.webmanifest', [PushController::class, 'manifest'])->middleware('feature:phone_notifications')->name('manifest');
Route::middleware(['auth', 'feature:phone_notifications', 'throttle:30,1'])->group(function () {
    Route::post('/push', [PushController::class, 'store'])->name('push.store');
});
// Also right after signing out. Only the browser itself knows the address it asks to forget.
Route::delete('/push', [PushController::class, 'destroy'])->middleware(['feature:phone_notifications', 'throttle:30,1'])->name('push.destroy');

Route::middleware(['auth', 'feature:groups'])->group(function () {
    Route::get('/groups', [GroupController::class, 'index'])->name('groups.index');
    Route::get('/groups/{group}', [GroupController::class, 'show'])->name('groups.show');
});

Route::get('/members/{user}/photos/{photo}', MemberPhotoController::class)
    ->whereNumber(['user', 'photo'])->name('members.photo');

Route::middleware(['auth', 'feature:messages'])->group(function () {
    Route::get('/messages', [MessageController::class, 'index'])->name('messages.index');
    Route::get('/messages/{conversation}', [MessageController::class, 'show'])->whereNumber('conversation')->name('messages.show');
    Route::get('/messages/to/{user}', [MessageController::class, 'create'])->name('messages.create');
    Route::post('/messages/to/{user}', [MessageController::class, 'store'])->name('messages.store');
    Route::post('/messages/block/{user}', [MessageController::class, 'block'])->name('messages.block');
    Route::post('/messages/unblock/{user}', [MessageController::class, 'unblock'])->name('messages.unblock');
});

Route::get('/comments/{comment}/photos/{photo}', CommentPhotoController::class)
    ->whereNumber('photo')->middleware('feature:conversations')->name('comments.photo');

// Linked from emails, so they work without signing in.
Route::middleware(['signed', 'throttle:60,1'])->group(function () {
    Route::get('/notifications/choices/{user}', [NotificationController::class, 'choices'])->name('notifications.choices');
    Route::post('/notifications/choices/{user}', [NotificationController::class, 'saveChoices']);
    Route::get('/unsubscribe/{user}/{topic}', [NotificationController::class, 'confirmUnsubscribe'])->name('notifications.unsubscribe');
    Route::post('/unsubscribe/{user}/{topic}', [NotificationController::class, 'unsubscribe']);
});

Route::post('/webhooks/resend', ResendController::class)->name('webhooks.resend');

// Safe to repeat: with nothing to stop, it just goes home.
Route::post('/impersonation/stop', fn () => redirect()->to(Impersonation::isActive() ? Impersonation::stop() : route('home')))->name('impersonation.stop');

// Catch-all for block-built pages: keep it last so real routes win.
Route::get('/{page}', PageController::class)->name('pages.show');
