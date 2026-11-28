<?php

declare(strict_types=1);

namespace App\Services\Tenant;

use App\Models\Tenant\Offer;
use Illuminate\Support\Facades\DB;

final class OfferResults
{
    /** @return array{invoice_count: int, returning_customers: int, bonus_points: int, discount_total: float, alerts: array<string, int>} */
    public function forOffer(Offer $offer): array
    {
        abort_unless(tenancy()->initialized, 404);
        $db = DB::connection('tenant');
        $applications = $db->table('invoice_promotion_applications')->where('offer_id', $offer->getKey());

        return [
            'invoice_count' => (clone $applications)->distinct()->count('invoice_id'),
            'returning_customers' => (clone $applications)
                ->join('loyalty_visits as offer_visit', 'offer_visit.invoice_id', '=', 'invoice_promotion_applications.invoice_id')
                ->whereExists(fn ($visit) => $visit->selectRaw('1')->from('loyalty_visits as return_visit')
                    ->whereColumn('return_visit.customer_id', 'offer_visit.customer_id')
                    ->whereColumn('return_visit.visited_on', '>', 'offer_visit.visited_on'))
                ->distinct()->count('offer_visit.customer_id'),
            'bonus_points' => (int) (clone $applications)->sum('bonus_points'),
            'discount_total' => (float) (clone $applications)->sum('discount_amount'),
            'alerts' => $db->table('wallet_notifications')->where('intent', 'like', 'offer:'.(int) $offer->getKey().':%')
                ->selectRaw(
                    'CASE WHEN status = ? AND attempted_at <= ? THEN ? ELSE status END AS delivery_status, COUNT(*) AS total',
                    ['sending', now()->subHour(), 'unconfirmed'],
                )
                ->groupBy('delivery_status')
                ->pluck('total', 'delivery_status')->map(fn ($count): int => (int) $count)->all(),
        ];
    }
}
