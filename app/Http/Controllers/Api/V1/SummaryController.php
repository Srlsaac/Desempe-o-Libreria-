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
            ],
        ]);
    }
}