<?php

namespace HiEvents\Services\Domain\Organizer;

use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\DomainObjects\OrganizerSettingDomainObject;
use HiEvents\Repository\Eloquent\Value\Relationship;
use HiEvents\Repository\Interfaces\OrganizerRepositoryInterface;
use HiEvents\Services\Domain\Event\DTO\EventSpamCheckContentDTO;
use HiEvents\Services\Domain\Event\EventSpamCheckContentService;

class OrganizerSpamCheckContentService
{
    private const string NAME_LABEL = 'organizer name';

    private const string DESCRIPTION_LABEL = 'organizer description';

    public function __construct(
        private readonly OrganizerRepositoryInterface $organizerRepository,
        private readonly EventSpamCheckContentService $eventSpamCheckContentService,
    ) {}

    public function loadOrganizer(int $organizerId): ?OrganizerDomainObject
    {
        /** @var OrganizerDomainObject|null $organizer */
        $organizer = $this->organizerRepository
            ->loadRelation(new Relationship(domainObject: OrganizerSettingDomainObject::class, name: 'organizer_settings'))
            ->findFirstWhere(['id' => $organizerId]);

        return $organizer;
    }

    public function buildForOrganizer(OrganizerDomainObject $organizer): EventSpamCheckContentDTO
    {
        $profile = $this->eventSpamCheckContentService->organizerProfileContent($organizer);

        return new EventSpamCheckContentDTO(
            title: $profile[self::NAME_LABEL],
            description: $profile[self::DESCRIPTION_LABEL],
            supplementaryContent: array_filter([
                ...array_diff_key($profile, [self::NAME_LABEL => null, self::DESCRIPTION_LABEL => null]),
                'organizer social handles' => $this->socialHandles($organizer),
            ], static fn (?string $value): bool => $value !== null && trim($value) !== ''),
        );
    }

    private function socialHandles(OrganizerDomainObject $organizer): ?string
    {
        $handles = $organizer->getOrganizerSettings()?->getSocialMediaHandles();

        if (! is_array($handles)) {
            return null;
        }

        $lines = [];

        foreach ($handles as $network => $handle) {
            if (is_string($handle) && trim($handle) !== '') {
                $lines[] = $network.': '.$handle;
            }
        }

        return implode(', ', $lines);
    }
}
