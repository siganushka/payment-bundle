<?php

declare(strict_types=1);

namespace Siganushka\PaymentBundle\Entity;

use Doctrine\ORM\Mapping as ORM;
use Siganushka\Contracts\Doctrine\TimestampableTrait;
use Siganushka\PaymentBundle\Model\PaymentInterface;
use Siganushka\PaymentBundle\Model\PaymentRefundInterface;
use Siganushka\PaymentBundle\Repository\PaymentRefundRepository;

/**
 * @template TPayment of PaymentInterface = PaymentInterface
 */
#[ORM\MappedSuperclass(repositoryClass: PaymentRefundRepository::class)]
#[ORM\UniqueConstraint(columns: ['number'])]
abstract class AbstractPaymentRefund implements PaymentRefundInterface
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    protected ?int $id = null;

    /**
     * @var TPayment|null
     */
    #[ORM\ManyToOne(inversedBy: 'refunds')]
    protected ?PaymentInterface $payment = null;

    #[ORM\Column]
    protected ?string $number = null;

    #[ORM\Column]
    protected ?int $amount = null;

    #[ORM\Column(nullable: true)]
    protected ?array $details = null;

    #[ORM\Column]
    protected bool $successful = false;

    #[ORM\Column(nullable: true)]
    protected ?string $failedReason = null;

    #[ORM\Column(nullable: true)]
    protected ?string $note = null;

    /**
     * @param TPayment|null $payment
     */
    public function __construct(?PaymentInterface $payment = null)
    {
        $this->payment = $payment;
    }

    /**
     * @return TPayment|null
     */
    public function getPayment(): ?PaymentInterface
    {
        return $this->payment;
    }

    /**
     * @param TPayment|null $payment
     */
    public function setPayment(?PaymentInterface $payment): static
    {
        $this->payment = $payment;

        return $this;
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

    public function setAmount(?int $amount): static
    {
        $this->amount = $amount;

        return $this;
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

    public function isSuccessful(): bool
    {
        return $this->successful;
    }

    public function setSuccessful(bool $successful): static
    {
        $this->successful = $successful;
        $this->payment?->resetRefundedAmount();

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

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): static
    {
        $this->note = $note;

        return $this;
    }
}
