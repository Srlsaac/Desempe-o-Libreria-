<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Author;
use App\Models\Book;
use App\Models\Category;
use App\Models\Loan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SummaryController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        $loans = Loan::query()
            ->when(! $user->isAdmin(), fn ($q) => $q->where('user_id', $user->id));

        $byStatus = (clone $loans)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $overdue = (clone $loans)
            ->where('status', 'active')
            ->whereDate('due_date', '<', today())
            ->count();

        $activeBooks = Book::where('active', true);

        // Últimos 6 meses (incluye el actual): préstamos solicitados y devueltos por mes.
        $desde = now()->startOfMonth()->subMonths(5);

        $solicitados = (clone $loans)
            ->where('created_at', '>=', $desde)
            ->pluck('created_at');

        $devueltos = (clone $loans)
            ->where('status', 'returned')
            ->where('return_date', '>=', $desde->toDateString())
            ->pluck('return_date');

        $porMes = collect(range(0, 5))->map(function ($i) use ($desde, $solicitados, $devueltos) {
            $clave = $desde->copy()->addMonths($i)->format('Y-m');

            return [
                'month' => $clave,
                'requested' => $solicitados->filter(fn ($f) => $f->format('Y-m') === $clave)->count(),
                'returned' => $devueltos->filter(fn ($f) => $f->format('Y-m') === $clave)->count(),
            ];
        })->values();

        return response()->json([
            'data' => [
                'scope' => $user->isAdmin() ? 'global' : 'personal',
                'books' => [
                    'total' => (clone $activeBooks)->count(),
                    'copies_total' => (int) (clone $activeBooks)->sum('copies_total'),
                    'copies_available' => (int) (clone $activeBooks)->sum('copies_available'),
                ],
                'authors' => Author::count(),
                'categories' => Category::count(),
                'loans' => [
                    'pending' => (int) $byStatus->get('pending', 0),
                    'active' => (int) $byStatus->get('active', 0),
                    'returned' => (int) $byStatus->get('returned', 0),
                    'rejected' => (int) $byStatus->get('rejected', 0),
                    'overdue' => $overdue,
                ],
                'loans_by_month' => $porMes,
            ],
        ]);
    }
}