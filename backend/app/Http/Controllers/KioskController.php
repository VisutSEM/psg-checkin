<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Support\QrToken;
use Illuminate\Http\Request;

class KioskController extends Controller
{
    public function qr(Request $request, Branch $branch)
    {
        abort_unless(hash_equals($branch->kiosk_key, (string) $request->header('X-Kiosk-Key')), 403);

        return [
            'branch' => $branch->name,
            'qr' => QrToken::make($branch->id, $branch->qr_secret),
        ];
    }
}
