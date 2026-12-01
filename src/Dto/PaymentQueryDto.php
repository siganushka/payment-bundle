<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle\Dto;

use Doctrine\Common\Collections\Expr\Comparison;
use Siganushka\GenericBundle\Attribute\QueryFilter;
use Siganushka\GenericBundle\Dto\DateRangeDto;
use Siganushka\PaymentBundle\Enum\PaymentState;

class PaymentQueryDto
{
    public function __construct(
        #[QueryFilter(expr: Comparison::CONTAINS)]
        public readonly ?string $number = null,
        #[QueryFilter(expr: Comparison::IN)]
        public readonly string|array|null $gateway = null,
        #[QueryFilter(expr: Comparison::IN)]
        public readonly PaymentState|array|null $state = null,
        #[QueryFilter(expr: ['startAt' => Comparison::GTE, 'endAt' => Comparison::LTE])]
        public readonly ?DateRangeDto $createdAt = null,
        public readonly ?string $dtype = null,
    ) {
    }
}
