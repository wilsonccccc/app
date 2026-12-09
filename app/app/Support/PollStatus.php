<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Sleep;
use RuntimeException;

class PollStatus
{
    protected Closure $requestFn;

    protected Closure $resolveFn;

    protected Closure $failureFn;

    protected ?Closure $successFn = null;

    protected int $attempts = 30;

    protected int $seconds = 1;

    protected ?Closure $timeoutFn = null;

    public static function request(Closure $callback): static
    {
        $instance = new static;
        $instance->requestFn = $callback;

        return $instance;
    }

    public function onResolve(Closure $callback): static
    {
        $this->resolveFn = $callback;

        return $this;
    }

    public function onFail(Closure $callback): static
    {
        $this->failureFn = $callback;

        return $this;
    }

    public function onSuccess(Closure $callback): static
    {
        $this->successFn = $callback;

        return $this;
    }

    public function every(int $seconds): static
    {
        $this->seconds = $seconds;

        return $this;
    }

    public function attempts(int $attempts): static
    {
        $this->attempts = $attempts;

        return $this;
    }

    public function timeout(Closure $callback): static
    {
        $this->timeoutFn = $callback;

        return $this;
    }

    public function start(): mixed
    {
        for ($i = 0; $i < $this->attempts; $i++) {
            $response = ($this->requestFn)();
            $result = ($this->resolveFn)($response);

            if ($result === 'success') {
                return $this->successFn ? ($this->successFn)($response) : null;
            }

            if ($result === 'failed') {
                ($this->failureFn)($response);
            }

            Sleep::for($this->seconds)->seconds();
        }

        if ($this->timeoutFn) {
            ($this->timeoutFn)();
        }

        throw new RuntimeException('Poll timed out');
    }
}
