<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Siganushka\Contracts\Doctrine\ExpirableTrait;
use Siganushka\Contracts\Doctrine\TimestampableTrait;
use Siganushka\GenericBundle\Utils\ClassUtils;
use Siganushka\PaymentBundle\Enum\PaymentState;
use Siganushka\PaymentBundle\Model\PaymentInterface;
use Siganushka\PaymentBundle\Model\PaymentRefundInterface;
use Siganushka\PaymentBundle\Repository\PaymentRepository;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * @template TRefund of PaymentRefundInterface = PaymentRefundInterface
 */
#[ORM\MappedSuperclass(repositoryClass: PaymentRepository::class)]
#[ORM\UniqueConstraint(columns: ['number'])]
#[ORM\HasLifecycleCallbacks]
abstract class AbstractPayment implements PaymentInterface
{
    use ExpirableTrait;
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null;

    #[ORM\Column]
    protected ?string $number = null;

    #[ORM\Column]
    protected ?int $amount = null;

    #[ORM\Column]
    protected ?int $refundedAmount = null;

    #[ORM\Column]
    protected readonly string $gateway;

    #[ORM\Column]
    protected ?string $currency = null;

    #[ORM\Column(nullable: true)]
    protected ?array $details = null;

    #[ORM\Column(enumType: PaymentState::class)]
    protected PaymentState $state = PaymentState::Pending;

    #[ORM\Column(nullable: true)]
    protected ?string $failedReason = null;

    /**
     * @var Collection<int, TRefund>
     */
    #[ORM\OneToMany(targetEntity: PaymentRefundInterface::class, mappedBy: 'payment', cascade: ['all'], orphanRemoval: true)]
    #[ORM\OrderBy(['id' => 'DESC'])]
    protected Collection $refunds;

    /**
     * @var string Cached inheritance type
     */
    private string $_type;

    public function __construct(string $gateway)
    {
        $this->gateway = $gateway;
        $this->refunds = new ArrayCollection();
    }

    public function getNumber(): ?string
    {
        return $this->number;
    }

    public function setNumber(string $number): static
    {
        $this->number = $number;

        return $this;
    }

    public function getAmount(): ?int
    {
        return $this->amount;
    }

    #[ORM\PreFlush]
    public function getRefundedAmount(): int
    {
        return $this->refundedAmount ??= $this->refunds->reduce(static fn (int $carry, PaymentRefundInterface $item) => $item->isSuccessful() ? $carry + $item->getAmount() : $carry, 0);
    }

    public function resetRefundedAmount(): static
    {
        $this->refundedAmount = null;

        return $this;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
    }

    public function getGateway(): string
    {
        return $this->gateway;
    }

    public function getDetails(): ?array
    {
        return $this->details;
    }

    public function setDetails(?array $details): static
    {
        $this->details = $details;

        return $this;
    }

    public function getFailedReason(): ?string
    {
        return $this->failedReason;
    }

    public function setFailedReason(?string $failedReason): static
    {
        $this->failedReason = $failedReason;

        return $this;
    }

    public function getState(): PaymentState
    {
        return $this->state;
    }

    public function setState(PaymentState $state): static
    {
        $this->state = $state;

        return $this;
    }

    /**
     * @return Collection<int, TRefund>
     */
    public function getRefunds(): Collection
    {
        return $this->refunds;
    }

    /**
     * @param TRefund $refund
     */
    public function addRefund(PaymentRefundInterface $refund): static
    {
        if (!$this->refunds->contains($refund)) {
            $this->resetRefundedAmount();
            $this->refunds[] = $refund;
            $refund->setPayment($this);
        }

        return $this;
    }

    /**
     * @param TRefund $refund
     */
    public function removeRefund(PaymentRefundInterface $refund): static
    {
        if ($this->refunds->removeElement($refund)) {
            $this->resetRefundedAmount();
            if ($refund->getPayment() === $this) {
                $refund->setPayment(null);
            }
        }

        return $this;
    }

    public function isRefundSupported(): bool
    {
        return PaymentState::Succeed === $this->state && \is_int($this->amount);
    }

    public function getRefundableAmount(): int
    {
        if (!$this->isRefundSupported()) {
            return 0;
        }

        // 退款以渠道异步通知为准，未成功且无失败原因的退款单视为处理中，同样占用可退额度。
        $pendingAmount = $this->refunds->reduce(static fn (int $carry, PaymentRefundInterface $item) => !$item->isSuccessful() && null === $item->getFailedReason() ? $carry + ($item->getAmount() ?? 0) : $carry, 0);

        return max(0, $this->amount - $this->getRefundedAmount() - $pendingAmount);
    }

    public function getType(): string
    {
        return $this->_type ??= ClassUtils::generateAlias($this);
    }

    public function getTitle(): string|TranslatableInterface
    {
        return new TranslatableMessage(\sprintf('payment.type.%s', $this->getType()));
    }

    public function context(): array
    {
        return [];
    }
}
