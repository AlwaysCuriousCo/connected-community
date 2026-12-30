{{-- Switches notifications on for this phone or computer. Asks the browser only after a tap. --}}
<div
    x-data="{
        state: 'loading',
        busy: false,
        error: '',
        key: @js(\App\Support\WebPush::publicKey()),
        async init() {
            const isApple = /iphone|ipad/i.test(navigator.userAgent) || (/macintosh/i.test(navigator.userAgent) && navigator.maxTouchPoints > 1);
            const isInstalled = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;

            if (! ('serviceWorker' in navigator) || ! ('PushManager' in window) || ! ('Notification' in window)) {
                this.state = isApple && ! isInstalled ? 'install' : 'unsupported';
                return;
            }

            if (Notification.permission === 'denied') {
                this.state = 'denied';
                return;
            }

            const worker = await navigator.serviceWorker.getRegistration('/');
            const subscription = await worker?.pushManager.getSubscription();

            // Tell the site again: it may have cleaned up since.
            if (subscription && await this.save(subscription).catch(() => false)) {
                this.state = 'on';
                return;
            }

            this.state = 'off';
        },
        async send(method, body) {
            const response = await fetch(@js(route('push.store')), {
                method,
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                body: JSON.stringify(body),
            });

            return response.ok;
        },
        save(subscription) {
            return this.send('POST', subscription.toJSON());
        },
        async on() {
            this.busy = true;
            this.error = '';

            try {
                if (await Notification.requestPermission() !== 'granted') {
                    this.state = Notification.permission === 'denied' ? 'denied' : 'off';
                    return;
                }

                await navigator.serviceWorker.register('/sw.js');
                const worker = await navigator.serviceWorker.ready;
                // One made with an older key of this site would never arrive.
                await (await worker.pushManager.getSubscription())?.unsubscribe();
                const key = Uint8Array.from(atob(this.key.replace(/-/g, '+').replace(/_/g, '/')), (letter) => letter.charCodeAt(0));
                const subscription = await worker.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key });

                if (! await this.save(subscription)) {
                    await subscription.unsubscribe();
                    throw new Error('not saved');
                }

                this.state = 'on';
            } catch (error) {
                this.error = 'That did not work. Please try again.';
            } finally {
                this.busy = false;
            }
        },
        async off() {
            this.busy = true;
            const worker = await navigator.serviceWorker.getRegistration('/');
            const subscription = await worker?.pushManager.getSubscription();

            if (subscription) {
                await this.send('DELETE', { endpoint: subscription.endpoint }).catch(() => {});
                await subscription.unsubscribe();
            }

            this.state = 'off';
            this.busy = false;
        },
    }"
    x-show="! ['loading', 'unsupported'].includes(state)"
    x-cloak
>
    <flux:card class="flex flex-wrap items-center justify-between gap-4">
        <div class="min-w-0 flex-1 basis-60">
            <flux:heading>On this device</flux:heading>
            <flux:text x-show="state === 'on'">You get a notification here when something is for you.</flux:text>
            <flux:text x-show="state === 'off'">Get a notification here when somebody answers you or an event changes.</flux:text>
            <flux:text x-show="state === 'denied'">Your browser blocks notifications from this site. You can allow them in its settings, and then load this page again.</flux:text>
            <flux:text x-show="state === 'install'">First put this site on your home screen: tap Share in Safari, then Add to Home Screen. Open it from there and come back to this page.</flux:text>
            <flux:text x-show="error" x-text="error" role="alert" class="text-red-600" />
        </div>
        <flux:button x-show="state === 'off'" x-on:click="on" x-bind:disabled="busy" variant="primary" size="sm" icon="bell">Switch on</flux:button>
        <flux:button x-show="state === 'on'" x-on:click="off" x-bind:disabled="busy" variant="ghost" size="sm">Switch off</flux:button>
    </flux:card>
</div>
