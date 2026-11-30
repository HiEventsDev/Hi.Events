@php /** @var \HiEvents\DomainObjects\MessageDomainObject $message */ @endphp
@php /** @var \HiEvents\DomainObjects\EventDomainObject $event */ @endphp
@php /** @var \HiEvents\DomainObjects\AccountDomainObject $account */ @endphp
@php /** @var array $failures */ @endphp
@php /** @var string $messageSubject */ @endphp
@php /** @var string $accountName */ @endphp
@php /** @var string $eventTitle */ @endphp
@php /** @var string[] $automaticCheckReasons */ @endphp
@php /** @var string $reviewUrl */ @endphp

<x-mail::message>
{{ __('A message is waiting for a person to review it before it is sent.') }}

## {{ __('Message Details') }}

**{{ __('Subject') }}:** {{ $messageSubject }}

**{{ __('Account') }}:** {{ $accountName }} (ID: {{ $account->getId() }})

**{{ __('Event') }}:** {{ $eventTitle }} (ID: {{ $event->getId() }})

**{{ __('Message ID') }}:** {{ $message->getId() }}

@if(count($failures) > 0)
## {{ __('Eligibility Failures') }}

@foreach($failures as $failure)
@php
    $failureLabels = [
        'stripe_not_connected' => __('Stripe payment account not connected'),
        'no_paid_orders' => __('No completed paid orders on this account'),
        'event_too_new' => __('Event was created less than 24 hours ago'),
    ];
@endphp
- {{ $failureLabels[$failure] ?? $failure }}
@endforeach
@endif

@if(count($automaticCheckReasons) > 0)
## {{ __('Automatic check') }}

@foreach($automaticCheckReasons as $reason)
- {{ $reason }}
@endforeach
@endif

<x-mail::button :url="$reviewUrl">
{{ __('Review Message') }}
</x-mail::button>

{{ __('Thank you') }}

</x-mail::message>
