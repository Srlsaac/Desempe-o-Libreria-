<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Loan;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

class ReportController extends Controller
{
    private const ESTADOS = [
        'pending' => 'Pendiente',
        'active' => 'Activo',
        'returned' => 'Devuelto',
        'rejected' => 'Rechazado',
    ];

    /**
     * Enlace de descarga de reporte
     *
     * Valida los filtros y devuelve una URL firmada que vence en 5 minutos.
     * Al abrirla se descarga el reporte de préstamos en Excel (`xlsx`) o PDF (`pdf`).
     * El administrador exporta todos los préstamos; el lector, solo los suyos.
     */
    public function link(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'format' => ['required', 'in:xlsx,pdf'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'status' => ['nullable', 'in:pending,active,returned,rejected'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
        ]);

        $filtros['user'] = $request->user()->id;

        $url = URL::temporarySignedRoute(
            'reports.download',
            now()->addMinutes(5),
            array_filter($filtros, fn ($v) => $v !== null && $v !== '')
        );

        return response()->json(['data' => ['url' => $url, 'expires_in' => 300]]);
    }

    /**
     * Descargar reporte
     *
     * Ruta firmada: no usa token, la firma de la URL es la autorización.
     *
     * @unauthenticated
     */
    public function download(Request $request)
    {
        $user = User::findOrFail($request->query('user'));
        $format = $request->query('format');

        abort_unless(in_array($format, ['xlsx', 'pdf'], true), 422);

        $loans = Loan::with(['book.category', 'user'])
            ->when(! $user->isAdmin(), fn ($q) => $q->where('user_id', $user->id))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('category_id'), fn ($q) => $q->whereHas(
                'book', fn ($b) => $b->where('category_id', $request->integer('category_id'))
            ))
            ->when($request->filled('from'), fn ($q) => $q->whereDate('created_at', '>=', $request->query('from')))
            ->when($request->filled('to'), fn ($q) => $q->whereDate('created_at', '<=', $request->query('to')))
            ->latest()
            ->get();

        $resumen = [
            'Total de préstamos' => $loans->count(),
            'Pendientes' => $loans->where('status', 'pending')->count(),
            'Activos' => $loans->where('status', 'active')->count(),
            'Devueltos' => $loans->where('status', 'returned')->count(),
            'Rechazados' => $loans->where('status', 'rejected')->count(),
            'Vencidos' => $loans->filter(fn ($l) => $l->isOverdue())->count(),
        ];

        $filtros = array_filter([
            'Desde' => $request->query('from'),
            'Hasta' => $request->query('to'),
            'Estado' => self::ESTADOS[$request->query('status')] ?? null,
            'Categoría' => $request->filled('category_id')
                ? Category::find($request->integer('category_id'))?->name
                : null,
        ]);

        $nombre = 'prestamos-'.now()->format('Ymd-His').'.'.$format;

        return $format === 'xlsx'
            ? $this->excel($loans, $resumen, $filtros, $nombre)
            : Pdf::loadView('reports.loans', [
                'loans' => $loans,
                'resumen' => $resumen,
                'filtros' => $filtros,
                'generado' => now(),
                'ambito' => $user->isAdmin() ? 'Todos los préstamos' : 'Mis préstamos',
            ])->setPaper('a4', 'landscape')->download($nombre);
    }

    private function excel($loans, array $resumen, array $filtros, string $nombre)
    {
        $ruta = tempnam(sys_get_temp_dir(), 'rep');
        $negrita = new Style(fontBold: true);

        $writer = new Writer();
        $writer->openToFile($ruta);

        $writer->getCurrentSheet()->setName('Préstamos');
        $writer->addRow(Row::fromValuesWithStyle(
            ['ID', 'Libro', 'Categoría', 'Usuario', 'Estado', 'Solicitado', 'Préstamo', 'Vence', 'Devuelto'],
            $negrita
        ));

        foreach ($loans as $l) {
            $writer->addRow(Row::fromValues([
                $l->id,
                $l->book?->title,
                $l->book?->category?->name,
                $l->user?->name,
                $l->statusLabel(),
                $l->created_at?->format('d/m/Y'),
                $l->loan_date?->format('d/m/Y'),
                $l->due_date?->format('d/m/Y'),
                $l->return_date?->format('d/m/Y'),
            ]));
        }

        $writer->addNewSheetAndMakeItCurrent()->setName('Resumen');
        $writer->addRow(Row::fromValuesWithStyle(['Indicador', 'Valor'], $negrita));

        foreach ($resumen as $indicador => $valor) {
            $writer->addRow(Row::fromValues([$indicador, $valor]));
        }

        foreach ($filtros as $nombreFiltro => $valor) {
            $writer->addRow(Row::fromValues(["Filtro: {$nombreFiltro}", $valor]));
        }

        $writer->close();

        return response()->download($ruta, $nombre)->deleteFileAfterSend(true);
    }
}