{{-- On the first page after signing out. See App\Listeners\StopPushOnThisDevice. --}}
@if (request()->cookie(\App\Listeners\StopPushOnThisDevice::COOKIE))
    @php(\Illuminate\Support\Facades\Cookie::queue(\Illuminate\Support\Facades\Cookie::forget(\App\Listeners\StopPushOnThisDevice::COOKIE)))
    <script>
        navigator.serviceWorker?.getRegistration('/')
            .then((worker) => worker?.pushManager?.getSubscription())
            .then((subscription) => subscription && Promise.allSettled([
                fetch(@js(route('push.destroy')), {
                    method: 'DELETE',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                    body: JSON.stringify({ endpoint: subscription.endpoint }),
                    keepalive: true,
                }),
                subscription.unsubscribe(),
            ]));
    </script>
@endif
