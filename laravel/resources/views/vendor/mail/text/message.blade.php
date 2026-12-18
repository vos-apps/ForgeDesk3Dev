{{-- Copy of Laravel's message layout with a process tag under the copyright line, so Outlook rules
     can filter on "message body includes" (FD-Shipping, FD-WorkOrder, FD-Purchasing, FD-SpecialOrder,
     FD-System, FD-Account). Each email passes its own footerTag; a new email needs one too. --}}
<x-mail::layout>
    {{-- Header --}}
    <x-slot:header>
        <x-mail::header :url="config('app.url')">
            {{ config('app.name') }}
        </x-mail::header>
    </x-slot:header>

    {{-- Body --}}
    {{ $slot }}

    {{-- Subcopy --}}
    @isset($subcopy)
        <x-slot:subcopy>
            <x-mail::subcopy>
                {{ $subcopy }}
            </x-mail::subcopy>
        </x-slot:subcopy>
    @endisset

    {{-- Footer --}}
    <x-slot:footer>
        <x-mail::footer>
            © {{ date('Y') }} {{ config('app.name') }}. @lang('All rights reserved.')
            @if(!empty($footerTag))

            {{ $footerTag }}
            @endif
        </x-mail::footer>
    </x-slot:footer>
</x-mail::layout>
