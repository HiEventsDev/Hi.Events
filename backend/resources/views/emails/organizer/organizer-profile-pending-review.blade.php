@php /** @var \HiEvents\DomainObjects\OrganizerDomainObject $organizer */ @endphp

<x-mail::message>
{{ __('Hi') }},

{{ __('Your organizer page ":name" has been temporarily unpublished while it undergoes a routine manual review.', ['name' => \HiEvents\Helper\StringHelper::escapeMarkdown((string) $organizer->getName())]) }}

{{ __('Our team will review your organizer page shortly. Once the review is complete, it will be published again automatically. No action is needed from you.') }}

{{ __('If you have any questions, please reply to this email.') }}

{{ __('Thank you') }}

</x-mail::message>
