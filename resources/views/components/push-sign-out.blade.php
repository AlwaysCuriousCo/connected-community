{{-- On the first page after signing out. See App\Listeners\StopPushOnThisDevice. --}}
@if (request()->cookie(\App\Listeners\StopPushOnThisDevice::COOKIE))
    @php(\Illuminate\Support\Facades\Cookie::queue(\Illuminate\Support\Facades\Cookie::forget(\App\Listeners\StopPushOnThisDevice::COOKIE)))
    <script>
        navigator.serviceWorker?.getRegistration('/')
            .then((worker) => worker?.pushManager?.getSubscription())
            .then((subscription) => subscription?.unsubscribe());
    </script>
@endif
