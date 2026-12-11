<?php

namespace HiEvents\DomainObjects;

class OrganizerSpamCheckDomainObject extends Generated\OrganizerSpamCheckDomainObjectAbstract
{
    private ?OrganizerDomainObject $organizer = null;

    public function setOrganizer(?OrganizerDomainObject $organizer): self
    {
        $this->organizer = $organizer;

        return $this;
    }

    public function getOrganizer(): ?OrganizerDomainObject
    {
        return $this->organizer;
    }
}
