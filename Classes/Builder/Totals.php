<?php

declare(strict_types=1);

namespace WerkraumMedia\CartPdfZugferd\Builder;

/**
 * Net amounts and tax per tax rate of an invoice, rounded to cents.
 */
final class Totals
{
    /**
     * @var array<string, array{rate: float, lines: float, charges: float, allowances: float, tax: float}>
     */
    private array $rates = [];

    public function addLine(float $rate, float $amount): void
    {
        $this->entry($rate);
        $this->rates[$this->key($rate)]['lines'] += $amount;
    }

    public function addCharge(float $rate, float $amount): void
    {
        $this->entry($rate);
        $this->rates[$this->key($rate)]['charges'] += $amount;
    }

    public function addAllowance(float $rate, float $amount): void
    {
        $this->entry($rate);
        $this->rates[$this->key($rate)]['allowances'] += $amount;
    }

    public function addTax(float $rate, float $amount): void
    {
        $this->entry($rate);
        $this->rates[$this->key($rate)]['tax'] += $amount;
    }

    /**
     * @return list<float> tax rates, highest first
     */
    public function rates(): array
    {
        $rates = array_column($this->rates, 'rate');
        rsort($rates);

        return $rates;
    }

    public function basis(float $rate): float
    {
        $entry = $this->rates[$this->key($rate)] ?? null;

        return $entry === null ? 0.0 : round($entry['lines'] + $entry['charges'] - $entry['allowances'], 2);
    }

    public function tax(float $rate): float
    {
        return round($this->rates[$this->key($rate)]['tax'] ?? 0.0, 2);
    }

    public function lineTotal(): float
    {
        return $this->sum('lines');
    }

    public function chargeTotal(): float
    {
        return $this->sum('charges');
    }

    public function allowanceTotal(): float
    {
        return $this->sum('allowances');
    }

    public function basisTotal(): float
    {
        return round($this->lineTotal() + $this->chargeTotal() - $this->allowanceTotal(), 2);
    }

    public function taxTotal(): float
    {
        return $this->sum('tax');
    }

    public function grandTotal(): float
    {
        return round($this->basisTotal() + $this->taxTotal(), 2);
    }

    /**
     * @param 'lines'|'charges'|'allowances'|'tax' $field
     */
    private function sum(string $field): float
    {
        return round(array_sum(array_column($this->rates, $field)), 2);
    }

    private function entry(float $rate): void
    {
        $this->rates[$this->key($rate)] ??= ['rate' => $rate, 'lines' => 0.0, 'charges' => 0.0, 'allowances' => 0.0, 'tax' => 0.0];
    }

    private function key(float $rate): string
    {
        return number_format($rate, 2, '.', '');
    }
}
