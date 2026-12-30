<?php

namespace App\Http\Controllers\Public;

use App\Enums\Delivery;
use App\Enums\NotificationTopic;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        return view('public.notifications.index', [
            'notifications' => $request->user()->notifications()->paginate(20),
            'hasUnread' => $request->user()->unreadNotifications()->exists(),
        ]);
    }

    /** Mark one as read on the way to what it is about. */
    public function open(Request $request, string $notification): RedirectResponse
    {
        $notification = $request->user()->notifications()->findOrFail($notification);
        $notification->markAsRead();

        return redirect()->to($notification->data['url'] ?? route('notifications.index'));
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return redirect()->route('notifications.index');
    }

    public function choices(User $user): View
    {
        return view('public.notifications.choices', ['user' => $user, 'topics' => NotificationTopic::availableTo($user)]);
    }

    public function saveChoices(Request $request, User $user): RedirectResponse
    {
        $choices = $request->validate(['choices' => ['required', 'array'], 'choices.*' => [Rule::enum(Delivery::class)]])['choices'];

        foreach (NotificationTopic::availableTo($user) as $topic) {
            if (isset($topic->choices()[$choices[$topic->value] ?? ''])) {
                $user->chooseDelivery($topic, Delivery::from($choices[$topic->value]));
            }
        }

        return redirect()->to($user->notificationChoicesUrl())->with('saved', true);
    }

    /** Asks first: mail scanners open every link in a message. */
    public function confirmUnsubscribe(User $user, NotificationTopic $topic): View
    {
        return view('public.notifications.unsubscribe', ['user' => $user, 'topic' => $topic, 'done' => false]);
    }

    /** Also what mail apps call from their own Unsubscribe button, without a session. */
    public function unsubscribe(User $user, NotificationTopic $topic): View
    {
        $user->chooseDelivery($topic, Delivery::Never);

        return view('public.notifications.unsubscribe', ['user' => $user, 'topic' => $topic, 'done' => true]);
    }
}
