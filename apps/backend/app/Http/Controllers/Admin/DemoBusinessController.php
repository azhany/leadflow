<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\FaqEntry;
use App\Models\SalesHandoff;
use App\Models\SimulatedDelivery;
use App\Services\ConversationService;
use App\Services\FaqFixtureImporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DemoBusinessController extends Controller
{
    public function show(): JsonResponse
    {
        $business = ConversationService::DEFAULT_BUSINESS_ID;
        $approved = FaqEntry::activeApproved($business);
        $deliveries = SimulatedDelivery::query()->whereHas('outboundMessage', fn ($query) => $query->where('business_id', $business));

        return response()->json([
            'name' => 'Seri Bersih',
            'approved_facts' => $approved->count(),
            'preview' => $approved->orderBy('faq_key')->limit(12)->get(['id', 'question', 'approved_answer', 'language', 'category']),
            'outcomes' => [
                'delivered_replies' => (clone $deliveries)->where('status', 'delivered')->whereNotNull('receipt_id')->count(),
                'handoffs' => SalesHandoff::where('business_id', $business)->count(),
                'failed_deliveries' => (clone $deliveries)->where('status', 'failed')->count(),
            ],
        ]);
    }

    public function seed(Request $request, FaqFixtureImporter $importer): JsonResponse
    {
        $result = $importer->import(FaqFixtureImporter::samplePath(), missingOnly: true);
        if ($result['created'] > 0) {
            AuditEvent::record('admin:'.$request->user()->getKey(), null, 'demo_business.sample_facts_added', null, $result);
        }

        return response()->json($result);
    }
}
