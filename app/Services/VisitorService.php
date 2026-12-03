<?php

namespace App\Services;

use App\DTO\VisitorDto;
use App\Repositories\VisitorRepository;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class VisitorService
{
    private $visitorRepository;

    public function __construct()
    {
        $this->visitorRepository = new VisitorRepository();
    }

    /**
     * Track a visitor. Deduplicates by IP per day — same IP won't be counted twice on the same day.
     */
    public function trackVisit(VisitorDto $visitorDto): array
    {
        // Check if this IP has already been recorded today
        if ($this->visitorRepository->hasVisitedToday($visitorDto->ip_address)) {
            return [
                'recorded' => false,
                'message' => 'Already tracked today',
            ];
        }

        $data = [
            'ip_address' => $visitorDto->ip_address,
            'visit_date' => Carbon::today()->toDateString(),
        ];

        try {
            $this->visitorRepository->create($data);
        } catch (QueryException $e) {
            $sqlState = $e->errorInfo[0] ?? null;
            if (in_array($sqlState, ['23505', '23000'], true)) {
                return [
                    'recorded' => false,
                    'message' => 'Already tracked today',
                ];
            }

            throw $e;
        }

        Cache::forget('visitor_stats_footer');

        return [
            'recorded' => true,
            'message' => 'Visit recorded',
        ];
    }

    /**
     * Get visitor statistics for the footer display.
     */
    public function getStats(): array
    {
        return cache()->remember('visitor_stats_footer', 60, function () {
            $total = $this->visitorRepository->getTotalCount();
            $today = $this->visitorRepository->getTodayCount();

            return [
                'total_visitors' => $total,
                'today_visitors' => $today,
                'last_updated'   => getLastUpdatedOn(),
            ];
        });
    }
}
