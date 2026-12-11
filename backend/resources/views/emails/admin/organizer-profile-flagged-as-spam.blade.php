@php /** @var \HiEvents\DomainObjects\OrganizerDomainObject $organizer */ @endphp
@php /** @var \HiEvents\DomainObjects\AccountDomainObject $account */ @endphp
@php /** @var array $verdict */ @endphp
@php /** @var string $reviewUrl */ @endphp

<x-mail::message>
{{ __('An organizer page has been flagged as potential spam and unpublished pending manual review.') }}

**{{ __('Organizer') }}:** {{ \HiEvents\Helper\StringHelper::escapeMarkdown((string) $organizer->getName()) }} (ID: {{ $organizer->getId() }})

**{{ __('Account') }}:** {{ \HiEvents\Helper\StringHelper::escapeMarkdown((string) $account->getName()) }} (ID: {{ $account->getId() }})

## {{ __('Verdict') }}

**{{ __('Confidence') }}:** {{ number_format(($verdict['confidence'] ?? 0) * 100) }}%

@foreach(($verdict['reasons'] ?? []) as $reason)
- {{ \HiEvents\Helper\StringHelper::escapeMarkdown((string) $reason) }}
@endforeach

<x-mail::button :url="$reviewUrl">
{{ __('Review Organizer Page') }}
</x-mail::button>

{{ __('Thank you') }}

</x-mail::message>
