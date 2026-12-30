{{-- Shown in every panel and on the public site while an admin is using someone else's account. --}}
@if (\App\Support\Impersonation::isActive() && auth()->check())
    {{-- Keeps the end of the page clear of the bar. Flux lays the public site out as a grid, hence the span. --}}
    <div class="col-span-full h-24 sm:h-14 print:hidden"></div>

    <div role="status" class="fixed inset-x-0 bottom-0 z-40 flex flex-wrap items-center justify-center gap-x-4 gap-y-2 bg-amber-300 px-4 py-2 text-sm text-amber-950 print:hidden">
        <span>You are using the site as <strong>{{ auth()->user()->name }}</strong></span>

        <form method="POST" action="{{ route('impersonation.stop') }}">
            @csrf
            <button type="submit" class="cursor-pointer rounded-md bg-amber-950 px-3 py-1.5 font-medium text-white hover:bg-amber-900">
                Return to my account
            </button>
        </form>
    </div>
@endif
