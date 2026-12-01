<?php

namespace HiEvents\Services\Application\Handlers\User\DTO;

use HiEvents\DataTransferObjects\BaseDTO;

class UpdateMeDTO extends BaseDTO
{
    public function __construct(
        public readonly int $id,
        public readonly int $account_id,
        public readonly ?string $first_name,
        public readonly ?string $last_name,
        public readonly ?string $email,
        public readonly ?string $timezone,
        public readonly ?string $password,
        public readonly ?string $current_password,
        public readonly ?string $locale,
        public readonly ?bool $marketing_opt_in = null,
        public readonly ?bool $notify_new_orders = null,
        public readonly ?bool $show_feature_tips = null,
        public readonly ?string $confirmation_password = null,
        public readonly ?string $reauth_proof = null,
        public readonly ?string $token_id = null,
    ) {}
}
