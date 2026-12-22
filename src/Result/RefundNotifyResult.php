<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle\Result;

class RefundNotifyResult extends NotifyResult
{
    private ?string $failedReason = null;

    public function getFailedReason(): ?string
    {
        return $this->failedReason;
    }

    public function setFailedReason(?string $failedReason): static
    {
        $this->failedReason = $failedReason;

        return $this;
    }
}
