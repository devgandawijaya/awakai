<?php

namespace App\Modules\Calendar\Controllers;

use App\Core\Responses\ApiResponse;
use App\Modules\Calendar\Services\CalendarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\Rule;

class CalendarController extends Controller
{
    public function __construct(
        protected CalendarService $calendarService
    ) {}

    public function events(Request $request): JsonResponse
    {
        $companyId = App::make('current_company_id');

        $request->validate([
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'brand_id' => ['nullable', 'uuid', Rule::exists('brands', 'id')->where('company_id', $companyId)],
        ]);
        $events = $this->calendarService->getCalendarEvents(
            companyId: $companyId,
            startDate: $request->input('start_date'),
            endDate: $request->input('end_date'),
            brandId: $request->input('brand_id')
        );

        return ApiResponse::success(
            data: $events,
            message: 'Event kalender berhasil dimuat.'
        );
    }

    public function reschedule(Request $request, string $postId): JsonResponse
    {
        $request->validate([
            'new_scheduled_at' => ['required', 'date'],
        ]);

        $updated = $this->calendarService->reschedule(
            postId: $postId,
            newScheduledAt: $request->input('new_scheduled_at')
        );

        return ApiResponse::success(
            data: $updated,
            message: 'Jadwal postingan berhasil diperbarui.'
        );
    }
}
