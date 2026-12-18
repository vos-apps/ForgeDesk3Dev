@component('mail::message', ['footerTag' => 'FD-Shipping'])
# {{ $heading }}

{{ $summary }}

@foreach($details as $label => $value)
- **{{ $label }}:** {{ $value }}
@endforeach

@if($notes)
**Notes**

> {{ $notes }}
@endif

@component('mail::button', ['url' => $url])
{{ $buttonLabel }}
@endcomponent

Regards,
The ForgeDesk Team
@endcomponent
