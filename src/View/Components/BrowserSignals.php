<?php

namespace Opportify\Laravel\View\Components;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\View\Component;
use Opportify\Laravel\BrowserSignals\BrowserSignals as BrowserSignalsService;

/**
 * `<x-opportify::browser-signals />`: prints the Opportify browser script in
 * your layout's `<head>` when Browser Signals is turned on. Prints nothing
 * otherwise.
 *
 * ```blade
 * <x-opportify::browser-signals />
 * <x-opportify::browser-signals :nonce="$cspNonce" />
 * ```
 */
class BrowserSignals extends Component
{
    public function __construct(
        private readonly BrowserSignalsService $browserSignals,
        public ?string $nonce = null,
    ) {
    }

    public function shouldRender(): bool
    {
        return $this->browserSignals->isEnabled();
    }

    public function render(): Htmlable
    {
        return $this->browserSignals->scriptTag($this->nonce);
    }
}
