<?php

declare(strict_types=1);

namespace Tests\Unit\Services\Domain\Organizer;

use HiEvents\DomainObjects\OrganizerDomainObject;
use HiEvents\DomainObjects\OrganizerSettingDomainObject;
use HiEvents\Repository\Interfaces\EmailTemplateRepositoryInterface;
use HiEvents\Repository\Interfaces\EventRepositoryInterface;
use HiEvents\Repository\Interfaces\OrganizerRepositoryInterface;
use HiEvents\Services\Domain\Email\EmailTemplateService;
use HiEvents\Services\Domain\Event\EventSpamCheckContentService;
use HiEvents\Services\Domain\Lineup\LineupHighlightSelector;
use HiEvents\Services\Domain\Organizer\OrganizerSpamCheckContentService;
use Mockery;
use Tests\TestCase;

class OrganizerSpamCheckContentServiceTest extends TestCase
{
    private OrganizerSpamCheckContentService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new OrganizerSpamCheckContentService(
            Mockery::mock(OrganizerRepositoryInterface::class),
            new EventSpamCheckContentService(
                Mockery::mock(EventRepositoryInterface::class),
                Mockery::mock(LineupHighlightSelector::class),
                Mockery::mock(EmailTemplateRepositoryInterface::class),
                Mockery::mock(EmailTemplateService::class),
            ),
        );
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_builds_the_profile_from_the_organizer_and_its_settings(): void
    {
        $content = $this->service->buildForOrganizer(
            (new OrganizerDomainObject)
                ->setName('The Global Display Solution')
                ->setDescription('<p>We sell <a href="https://shop.example/sign-holders">sign holders</a></p>')
                ->setWebsite('https://shop.example')
                ->setOrganizerSettings((new OrganizerSettingDomainObject)
                    ->setSeoTitle('Retail displays')
                    ->setSocialMediaHandles(['twitter' => 'shopexample', 'facebook' => ''])
                    ->setHomepageSections([['heading' => 'Why us', 'body' => '<p>Cheap price tag holders</p>']])),
        );

        $this->assertSame('The Global Display Solution', $content->title);
        $this->assertSame('<p>We sell <a href="https://shop.example/sign-holders">sign holders</a></p>', $content->description);
        $this->assertSame([
            'organizer website' => 'https://shop.example',
            'organizer seo title' => 'Retail displays',
            'organizer homepage section 1 heading' => 'Why us',
            'organizer homepage section 1 body' => '<p>Cheap price tag holders</p>',
            'organizer social handles' => 'twitter: shopexample',
        ], $content->supplementaryContent);
    }

    public function test_an_organizer_without_settings_or_description_still_builds(): void
    {
        $content = $this->service->buildForOrganizer((new OrganizerDomainObject)->setName('Dave'));

        $this->assertSame('Dave', $content->title);
        $this->assertNull($content->description);
        $this->assertSame([], $content->supplementaryContent);
    }
}
