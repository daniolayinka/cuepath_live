<?php

namespace App;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

final class StaleCheckoutQuote extends ConflictHttpException
{
    public function __construct()
    {
        parent::__construct('Plan pricing changed. Review the updated total before checking out.');
    }

    public function render(Request $request): RedirectResponse|JsonResponse
    {
        if ($request->header('X-Inertia') || ! $request->expectsJson()) {
            return redirect()->route('billing', status: 303)->withErrors(['stale_quote' => $this->getMessage()]);
        }

        return response()->json(['code' => 'stale_quote', 'message' => $this->getMessage()], 409);
    }
}
