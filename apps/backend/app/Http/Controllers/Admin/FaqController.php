<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\FaqEditorialService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FaqController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['page' => ['sometimes', 'integer', 'min:1', 'max:100000']]);

        return response()->json(FaqEditorialService::entries()->orderBy('id')->simplePaginate(30, page: $data['page'] ?? 1));
    }

    public function draft(string $id, Request $request, FaqEditorialService $faqs): JsonResponse
    {
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:0'],
            'question' => ['required', 'string', 'max:500', 'not_regex:/\x00/'],
            'approved_answer' => ['required', 'string', 'max:4000', 'not_regex:/\x00/'],
            'language' => ['required', 'in:en,ms'],
            'category' => ['required', 'in:hours,service-area,policy,services,pricing,payment,other'],
        ]);
        $revision = (int) $data['revision'];
        unset($data['revision']);

        return response()->json($faqs->saveDraft($id, $revision, $data, $request->user()));
    }

    public function publish(string $id, Request $request, FaqEditorialService $faqs): JsonResponse
    {
        $revision = $request->validate(['revision' => ['required', 'integer', 'min:1']])['revision'];

        return response()->json($faqs->publish($id, (int) $revision, $request->user()));
    }

    public function withdraw(string $id, Request $request, FaqEditorialService $faqs): JsonResponse
    {
        $revision = $request->validate(['revision' => ['required', 'integer', 'min:1']])['revision'];

        return response()->json($faqs->withdraw($id, (int) $revision, $request->user()));
    }
}
