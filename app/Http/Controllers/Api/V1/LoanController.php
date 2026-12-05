<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoanRequest;
use App\Http\Resources\LoanResource;
use App\Models\Book;
use App\Models\Loan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class LoanController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Loan::class);

        $request->validate([
            'status' => ['nullable', 'in:pending,active,returned,rejected'],
            'overdue' => ['nullable', 'boolean'],
            'user_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $user = $request->user();
        $perPage = min(max($request->integer('per_page', 10), 1), 50);

        $loans = Loan::with(['book', 'user'])
            ->when(! $user->isAdmin(), fn ($q) => $q->where('user_id', $user->id))
            ->when($user->isAdmin() && $request->filled('user_id'), fn ($q) => $q->where('user_id', $request->integer('user_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->boolean('overdue'), fn ($q) => $q->where('status', 'active')->whereDate('due_date', '<', today()))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('created_at', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('created_at', '<=', $request->query('to')))
            ->latest()
            ->paginate($perPage)
            ->withQueryString();

        return LoanResource::collection($loans);
    }

    public function show(Loan $loan): LoanResource
    {
        Gate::authorize('view', $loan);

        return new LoanResource($loan->load(['book', 'user']));
    }

    public function store(LoanRequest $request): LoanResource
    {
        $user = $request->user();
        $book = Book::findOrFail($request->validated('book_id'));

        if (! $book->active) {
            throw ValidationException::withMessages(['book_id' => ['Este libro no está disponible en el catálogo.']]);
        }

        if ($book->copies_available < 1) {
            throw ValidationException::withMessages(['book_id' => ['Este libro no tiene copias disponibles.']]);
        }

        $enCurso = $user->loans()->whereIn('status', ['pending', 'active'])->count();

        if ($enCurso >= 3) {
            throw ValidationException::withMessages(['book_id' => ['No puedes tener más de 3 préstamos activos al mismo tiempo.']]);
        }

        $loan = Loan::create([
            'book_id' => $book->id,
            'user_id' => $user->id,
            'status' => 'pending',
        ]);

        return new LoanResource($loan->load(['book', 'user']));
    }

    public function approve(Loan $loan): LoanResource
    {
        Gate::authorize('approve', $loan);

        if ($loan->status !== 'pending') {
            throw ValidationException::withMessages(['status' => ['Solo se pueden aprobar solicitudes pendientes.']]);
        }

        DB::transaction(function () use ($loan) {
            $book = Book::whereKey($loan->book_id)->lockForUpdate()->first();

            if ($book->copies_available < 1) {
                throw ValidationException::withMessages(['book_id' => ['El libro ya no tiene copias disponibles.']]);
            }

            $book->decrement('copies_available');

            $loan->update([
                'status' => 'active',
                'loan_date' => today(),
                'due_date' => today()->addDays(15),
            ]);
        });

        return new LoanResource($loan->load(['book', 'user']));
    }

    public function reject(Loan $loan): LoanResource
    {
        Gate::authorize('reject', $loan);

        if ($loan->status !== 'pending') {
            throw ValidationException::withMessages(['status' => ['Solo se pueden rechazar solicitudes pendientes.']]);
        }

        $loan->update(['status' => 'rejected']);

        return new LoanResource($loan->load(['book', 'user']));
    }

    public function markReturned(Loan $loan): LoanResource
    {
        Gate::authorize('markReturned', $loan);

        if ($loan->status !== 'active') {
            throw ValidationException::withMessages(['status' => ['Solo se pueden devolver préstamos activos.']]);
        }

        DB::transaction(function () use ($loan) {
            $loan->book()->increment('copies_available');

            $loan->update([
                'status' => 'returned',
                'return_date' => today(),
            ]);
        });

        return new LoanResource($loan->load(['book', 'user']));
    }

    public function destroy(Loan $loan): Response
    {
        Gate::authorize('delete', $loan);

        if ($loan->status !== 'pending') {
            throw ValidationException::withMessages(['status' => ['Solo se pueden cancelar solicitudes pendientes.']]);
        }

        $loan->delete();

        return response()->noContent();
    }
}