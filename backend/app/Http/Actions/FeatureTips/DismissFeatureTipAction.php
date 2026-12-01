<?php

declare(strict_types=1);

namespace HiEvents\Http\Actions\FeatureTips;

use HiEvents\DomainObjects\Enums\FeatureTip;
use HiEvents\Http\Actions\BaseAction;
use HiEvents\Services\Application\Handlers\FeatureTip\DismissFeatureTipHandler;
use HiEvents\Services\Application\Handlers\FeatureTip\DTO\DismissFeatureTipDTO;
use Symfony\Component\HttpFoundation\Response;

class DismissFeatureTipAction extends BaseAction
{
    public function __construct(
        private readonly DismissFeatureTipHandler $handler,
    ) {}

    public function __invoke(string $tip): Response
    {
        $featureTip = FeatureTip::tryFrom($tip);

        if ($featureTip === null) {
            return $this->notFoundResponse();
        }

        if ($this->isImpersonating()) {
            return $this->noContentResponse();
        }

        $this->handler->handle(new DismissFeatureTipDTO(
            userId: $this->getAuthenticatedUser()->getId(),
            tip: $featureTip,
        ));

        return $this->noContentResponse();
    }
}
