<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateMainCenterRequest;
use Illuminate\Http\Response;

class MainCenterController extends Controller
{
    /**
     * Set the arena the user runs games at. Every player added afterwards
     * gets this center; players already on the board keep theirs.
     */
    public function update(UpdateMainCenterRequest $request): Response
    {
        $user = $request->user();
        $user->center_id = $request->validated('center_id');
        $user->save();

        return response()->noContent();
    }
}
