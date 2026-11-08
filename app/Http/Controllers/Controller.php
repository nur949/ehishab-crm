<?php

namespace App\Http\Controllers;

abstract class Controller
{
    /**
     * Success response for both plain form posts and the AJAX forms in ui.js:
     * JSON with a toast message (and where to go next), or a redirect with a flash.
     */
    protected function done(string $message, ?string $redirect = null)
    {
        if (request()->expectsJson()) {
            return response()->json(['message' => $message, 'redirect' => $redirect]);
        }

        return ($redirect ? redirect($redirect) : back())->with('success', $message);
    }

    protected function failed(string $message)
    {
        if (request()->expectsJson()) {
            return response()->json(['message' => $message], 422);
        }

        return back()->with('error', $message);
    }
}
