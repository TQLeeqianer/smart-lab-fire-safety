<?php

namespace App\Services\Assistant;

/** Evaluates + - * / and brackets without eval(), for the assistant's calculate tool. */
final class ArithmeticParser
{
    private int $pos = 0;

    private string $src;

    public function __construct(string $expression)
    {
        $this->src = preg_replace('/\s+/', '', $expression);
    }

    public function evaluate(): float
    {
        $value = $this->sum();
        if ($this->pos !== strlen($this->src)) {
            throw new \InvalidArgumentException('Unexpected input.');
        }

        return $value;
    }

    private function sum(): float
    {
        $value = $this->product();
        while (in_array($this->peek(), ['+', '-'], true)) {
            $op = $this->src[$this->pos++];
            $value = $op === '+' ? $value + $this->product() : $value - $this->product();
        }

        return $value;
    }

    private function product(): float
    {
        $value = $this->factor();
        while (in_array($this->peek(), ['*', '/'], true)) {
            $op = $this->src[$this->pos++];
            $right = $this->factor();
            if ($op === '/' && $right == 0.0) {
                throw new \DivisionByZeroError('Division by zero.');
            }
            $value = $op === '*' ? $value * $right : $value / $right;
        }

        return $value;
    }

    private function factor(): float
    {
        if ($this->peek() === '-') {
            $this->pos++;

            return -$this->factor();
        }
        if ($this->peek() === '(') {
            $this->pos++;
            $value = $this->sum();
            if ($this->peek() !== ')') {
                throw new \InvalidArgumentException('Missing bracket.');
            }
            $this->pos++;

            return $value;
        }
        if (! preg_match('/\G\d+(?:\.\d+)?/', $this->src, $m, 0, $this->pos)) {
            throw new \InvalidArgumentException('Number expected.');
        }
        $this->pos += strlen($m[0]);

        return (float) $m[0];
    }

    private function peek(): ?string
    {
        return $this->src[$this->pos] ?? null;
    }
}
