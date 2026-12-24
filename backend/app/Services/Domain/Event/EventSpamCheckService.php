<?php

namespace HiEvents\Services\Domain\Event;

use ArrayAccess;
use HiEvents\DomainObjects\Status\EventStatus;
use HiEvents\Services\Domain\Event\DTO\EventSpamCheckContentDTO;
use HiEvents\Services\Domain\Event\DTO\EventSpamCheckResultDTO;
use HiEvents\Services\Infrastructure\Ai\Agents\EventSpamDetectionAgent;
use HiEvents\Services\Infrastructure\Ai\Agents\OrganizerProfileSpamDetectionAgent;
use Illuminate\Config\Repository;

class EventSpamCheckService
{
    public const CHECKED_EVENT_STATUSES = [
        EventStatus::LIVE->name,
        EventStatus::ARCHIVED->name,
    ];

    private const int TITLE_MAX_LENGTH = 500;

    private const int DESCRIPTION_MAX_LENGTH = 4000;

    private const int SUPPLEMENTARY_MAX_LENGTH = 4000;

    private const int SUPPLEMENTARY_ITEM_MAX_LENGTH = 500;

    private const int LABEL_MAX_LENGTH = 100;

    private const int EMAIL_TEMPLATE_SOURCE_ITEM_MAX_LENGTH = 6000;

    private const int EMAIL_TEMPLATE_RENDERED_ITEM_MAX_LENGTH = 3000;

    private const int LINK_MAX_LENGTH = 300;

    private const int MAX_LINKS = 30;

    private const array EMAIL_FIRST_LABEL_PATTERNS = [
        '/^organizer name$/',
        '/^'.EventSpamCheckContentService::TICKET_EMAIL_LABEL_PREFIX.'/',
        '/^product \d+ title$/',
        '/^category \d+ name$/',
        '/^(offline payment instructions|post-checkout message|online event connection details|email footer message)$/',
    ];

    public function __construct(
        private readonly Repository $config,
    ) {}

    public function isEnabled(): bool
    {
        return $this->config->get('app.saas_mode_enabled')
            && $this->config->get('app.event_spam_check_enabled')
            && $this->config->get('ai.providers.anthropic.key');
    }

    public function checkContent(EventSpamCheckContentDTO $content): EventSpamCheckResultDTO
    {
        return $this->toResult(
            (new EventSpamDetectionAgent)->prompt($this->buildPrompt($content)),
            EventSpamDetectionAgent::MODEL,
        );
    }

    public function checkOrganizerProfile(EventSpamCheckContentDTO $content): EventSpamCheckResultDTO
    {
        return $this->toResult(
            (new OrganizerProfileSpamDetectionAgent)->prompt($this->buildOrganizerProfilePrompt($content)),
            OrganizerProfileSpamDetectionAgent::MODEL,
        );
    }

    public function hashContent(EventSpamCheckContentDTO $content): string
    {
        return hash('sha256', implode("\n", [
            $content->title ?? '',
            $content->description ?? '',
            ...array_map(
                static fn (string $label, string $value): string => $label.':'.$value,
                array_keys($content->supplementaryContent),
                array_values($content->supplementaryContent),
            ),
            ...array_map(
                static fn (string $label, string $value): string => $label.':'.$value,
                array_keys($content->emailTemplates),
                array_values($content->emailTemplates),
            ),
        ]));
    }

    private function buildPrompt(EventSpamCheckContentDTO $content): string
    {
        $content = $this->emailFirst($content);
        $title = $this->toPlainText($content->title, self::TITLE_MAX_LENGTH);
        $description = $this->toPlainText($content->description, self::DESCRIPTION_MAX_LENGTH);
        $supplementary = $this->buildSupplementary($content);
        $emailTemplates = $this->buildEmailTemplates($content);
        $links = implode("\n", $this->extractLinks($content));

        return <<<PROMPT
        <event_content>
        <title>{$title}</title>
        <description>{$description}</description>
        <additional_content>
        {$supplementary}
        </additional_content>
        <email_templates>
        {$emailTemplates}
        </email_templates>
        <links>
        {$links}
        </links>
        </event_content>
        PROMPT;
    }

    private function buildOrganizerProfilePrompt(EventSpamCheckContentDTO $content): string
    {
        $name = $this->toPlainText($content->title, self::TITLE_MAX_LENGTH);
        $description = $this->toPlainText($content->description, self::DESCRIPTION_MAX_LENGTH);
        $supplementary = $this->buildSupplementary($content);
        $links = implode("\n", $this->extractLinks($content));

        return <<<PROMPT
        <organizer_profile>
        <name>{$name}</name>
        <description>{$description}</description>
        <additional_content>
        {$supplementary}
        </additional_content>
        <links>
        {$links}
        </links>
        </organizer_profile>
        PROMPT;
    }

    private function toResult(ArrayAccess $response, string $model): EventSpamCheckResultDTO
    {
        $confidence = (float) ($response['confidence'] ?? 0.0);
        $threshold = (float) $this->config->get('app.event_spam_check_confidence_threshold');

        return new EventSpamCheckResultDTO(
            isSpam: (bool) ($response['is_spam'] ?? false) && $confidence >= $threshold,
            confidence: $confidence,
            reasons: array_values(array_map('strval', (array) ($response['reasons'] ?? []))),
            model: $model,
        );
    }

    private function emailFirst(EventSpamCheckContentDTO $content): EventSpamCheckContentDTO
    {
        $tiers = [];

        foreach ($content->supplementaryContent as $label => $value) {
            $tiers[$this->emailFirstTier((string) $label)][$label] = $value;
        }

        ksort($tiers);

        return new EventSpamCheckContentDTO(
            title: $content->title,
            description: $content->description,
            supplementaryContent: array_merge([], ...$tiers),
            emailTemplates: $content->emailTemplates,
            renderedEmailTemplates: $content->renderedEmailTemplates,
        );
    }

    private function emailFirstTier(string $label): int
    {
        foreach (self::EMAIL_FIRST_LABEL_PATTERNS as $tier => $pattern) {
            if (preg_match($pattern, $label) === 1) {
                return $tier;
            }
        }

        return count(self::EMAIL_FIRST_LABEL_PATTERNS);
    }

    private function buildSupplementary(EventSpamCheckContentDTO $content): string
    {
        $lines = [];
        $remaining = self::SUPPLEMENTARY_MAX_LENGTH;

        foreach ($content->supplementaryContent as $label => $value) {
            if ($remaining <= 0) {
                break;
            }

            $text = $this->toPlainText($value, min(self::SUPPLEMENTARY_ITEM_MAX_LENGTH, $remaining));

            if ($text === '') {
                continue;
            }

            $remaining -= mb_strlen($text);
            $lines[] = $this->toPlainText($label, self::LABEL_MAX_LENGTH).': '.$text;
        }

        return implode("\n", $lines);
    }

    private function buildEmailTemplates(EventSpamCheckContentDTO $content): string
    {
        return implode("\n", [
            ...$this->labelledLines($content->emailTemplates, self::EMAIL_TEMPLATE_SOURCE_ITEM_MAX_LENGTH),
            ...$this->labelledLines($content->renderedEmailTemplates, self::EMAIL_TEMPLATE_RENDERED_ITEM_MAX_LENGTH),
        ]);
    }

    /**
     * @param  array<string, string>  $items
     * @return string[]
     */
    private function labelledLines(array $items, int $maxLength): array
    {
        $lines = [];

        foreach ($items as $label => $value) {
            $text = $this->toPlainText($value, $maxLength);

            if ($text !== '') {
                $lines[] = $this->toPlainText($label, self::LABEL_MAX_LENGTH).': '.$text;
            }
        }

        return $lines;
    }

    private function toPlainText(?string $html, int $maxLength): string
    {
        $withInlineUrls = preg_replace_callback(
            '/<a\b[^>]*\bhref=["\']([^"\']*)["\'][^>]*>(.*?)<\/a>/is',
            fn (array $anchor): string => strip_tags($anchor[2]).' ('.$this->sanitiseUrl($anchor[1]).')',
            $html ?? '',
        );

        return mb_substr(trim(strip_tags($withInlineUrls ?? $html ?? '')), 0, $maxLength);
    }

    /**
     * @return string[]
     */
    private function extractLinks(EventSpamCheckContentDTO $content): array
    {
        $links = [];

        foreach ($content->allHtml() as $html) {
            preg_match_all('/<a\b[^>]*\bhref=["\']([^"\']+)["\']/i', $html, $matches);

            foreach ($matches[1] as $url) {
                $links[] = $this->sanitiseUrl($url);
            }
        }

        return array_slice(array_values(array_unique(array_filter($links))), 0, self::MAX_LINKS);
    }

    private function sanitiseUrl(string $url): string
    {
        return mb_substr(trim(str_replace(['<', '>'], '', $url)), 0, self::LINK_MAX_LENGTH);
    }
}
