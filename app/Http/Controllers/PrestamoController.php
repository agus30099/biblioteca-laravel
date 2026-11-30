<?php

namespace App\Http\Controllers;

use App\Models\Prestamo;
use App\Models\Libro;
use App\Models\Lector;
use Illuminate\Http\Request;
use Barryvdh\DomPDF\Facade\Pdf;

class PrestamoController extends Controller
{
    /**
     * Verifica si el usuario es administrador o bibliotecario.
     */
    private function esPersonal()
    {
        return in_array(auth()->user()->role, ['admin', 'bibliotecario']);
    }

    public function index(Request $request)
    {
        $estado = $request->query('estado');
        $estadosPermitidos = ['Solicitado', 'Aprobado', 'Prestado', 'Devuelto'];

        if ($estado !== null && !in_array($estado, $estadosPermitidos, true)) {
            abort(400, 'El filtro de estado no es válido.');
        }

        $query = Prestamo::with(['libro', 'lector']);

        // Admin y bibliotecario pueden ver todos los préstamos.
        // Los lectores solamente pueden ver los propios.
        if (!$this->esPersonal()) {
            $query->whereHas('lector', function ($query) {
                $query->where('email', auth()->user()->email);
            });
        }

        if ($estado !== null) {
            $query->where('estado', $estado);
        }

        $prestamos = $query->latest()->paginate(10)->withQueryString();

        // Recomendaciones personalizadas para lectores.
        $recomendados = collect();

        if (auth()->user()->isLector()) {
            $lector = Lector::where('email', auth()->user()->email)->first();

            if ($lector) {
                $categoriasLeidas = Prestamo::where('lector_id', $lector->id)
                    ->whereIn('estado', ['Prestado', 'Devuelto'])
                    ->with('libro:id,categoria_id')
                    ->get()
                    ->pluck('libro.categoria_id')
                    ->filter()
                    ->unique();

                $librosYaSolicitados = Prestamo::where('lector_id', $lector->id)
                    ->pluck('libro_id');

                if ($categoriasLeidas->isNotEmpty()) {
                    $recomendados = Libro::with(['categoria', 'autor'])
                        ->whereIn('categoria_id', $categoriasLeidas)
                        ->whereNotIn('id', $librosYaSolicitados)
                        ->where('stock', '>', 0)
                        ->inRandomOrder()
                        ->take(4)
                        ->get();
                }

                if ($recomendados->isEmpty()) {
                    $recomendados = Libro::with(['categoria', 'autor'])
                        ->withCount('prestamos')
                        ->whereNotIn('id', $librosYaSolicitados)
                        ->where('stock', '>', 0)
                        ->orderByDesc('prestamos_count')
                        ->take(4)
                        ->get();
                }
            }
        }

        return view('prestamos.index', compact(
            'prestamos',
            'estado',
            'recomendados'
        ));
    }

    public function create()
    {
        if (!$this->esPersonal()) {
            abort(403, 'Acceso denegado. Solo el personal de biblioteca puede registrar préstamos.');
        }

        $libros = Libro::where('stock', '>', 0)->get();
        $lectores = Lector::all();

        return view('prestamos.create', compact('libros', 'lectores'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'libro_id' => 'required|exists:libros,id',
            'fecha_prestamo' => 'required|date',
        ]);

        $libro = Libro::findOrFail($request->libro_id);

        if ($libro->stock <= 0) {
            return back()->withErrors([
                'error' => 'No hay ejemplares disponibles.'
            ]);
        }

        $lector_id = null;

        // Admin y bibliotecario registran préstamos directamente.
        if ($this->esPersonal()) {
            $request->validate([
                'lector_id' => 'required|exists:lectors,id'
            ]);

            $lector_id = $request->lector_id;
        } else {
            // El lector solamente puede solicitar para sí mismo.
            $lector = Lector::where('email', auth()->user()->email)->first();

            if (!$lector) {
                return back()->withErrors([
                    'error' => 'Tu cuenta no está vinculada a un perfil de lector. Pide al bibliotecario que te registre.'
                ]);
            }

            $lector_id = $lector->id;
        }

        $estadoInicial = $this->esPersonal()
            ? 'Prestado'
            : 'Solicitado';

        $fechaLimite = date(
            'Y-m-d',
            strtotime($request->fecha_prestamo . ' +7 days')
        );

        Prestamo::create([
            'libro_id' => $request->libro_id,
            'lector_id' => $lector_id,
            'fecha_prestamo' => $request->fecha_prestamo,
            'fecha_limite' => $fechaLimite,
            'estado' => $estadoInicial
        ]);

        // Solo se descuenta stock cuando el personal registra
        // el préstamo como entregado.
        if ($estadoInicial == 'Prestado') {
            $libro->decrement('stock');

            return redirect()
                ->route('prestamos.index')
                ->with('success', 'Préstamo registrado exitosamente.');
        }

        return redirect()
            ->route('libros.index')
            ->with('success', 'Solicitud enviada. El bibliotecario la revisará pronto.');
    }

    public function edit(Prestamo $prestamo)
    {
        if (!$this->esPersonal()) {
            abort(403);
        }

        return view('prestamos.edit', compact('prestamo'));
    }

    public function update(Request $request, Prestamo $prestamo)
    {
        if (!$this->esPersonal()) {
            abort(403);
        }

        if ($request->estado == 'Devuelto' && $prestamo->estado == 'Prestado') {
            $fechaDevolucionReal = date('Y-m-d');
            $multa = 0;

            if (
                $prestamo->fecha_limite != null &&
                $fechaDevolucionReal > $prestamo->fecha_limite
            ) {
                $fechaLimiteObj = new \DateTime($prestamo->fecha_limite);
                $fechaDevolucionObj = new \DateTime($fechaDevolucionReal);

                $diferencia = $fechaLimiteObj->diff($fechaDevolucionObj);
                $diasRetraso = $diferencia->days;

                $multa = $diasRetraso * 10;
            }

            $prestamo->update([
                'estado' => 'Devuelto',
                'fecha_devolucion' => $fechaDevolucionReal,
                'multa' => $multa
            ]);

            $prestamo->libro->increment('stock');

            if ($multa > 0) {
                return redirect()
                    ->route('prestamos.index')
                    ->with('success', "Libro devuelto. Se generó una multa de $$multa por retraso.");
            }
        }

        return redirect()
            ->route('prestamos.index')
            ->with('success', 'Libro devuelto a tiempo. Sin multas.');
    }

    public function destroy(Prestamo $prestamo)
    {
        if (!$this->esPersonal()) {
            abort(403);
        }

        if ($prestamo->estado == 'Prestado') {
            $prestamo->libro->increment('stock');
        }

        $prestamo->delete();

        return redirect()
            ->route('prestamos.index')
            ->with('success', 'Préstamo eliminado.');
    }

    public function renovar(Prestamo $prestamo)
    {
        if ($prestamo->estado == 'Prestado') {
            $nuevaFechaLimite = date(
                'Y-m-d',
                strtotime($prestamo->fecha_limite . ' +7 days')
            );

            $prestamo->update([
                'fecha_limite' => $nuevaFechaLimite
            ]);

            return redirect()
                ->route('prestamos.index')
                ->with('success', 'Préstamo renovado. Nueva fecha límite: ' . $nuevaFechaLimite);
        }

        return redirect()
            ->route('prestamos.index')
            ->withErrors([
                'error' => 'Solo se pueden renovar préstamos activos.'
            ]);
    }

    public function aprobar(Prestamo $prestamo)
    {
        if (!$this->esPersonal()) {
            abort(403);
        }

        if ($prestamo->estado == 'Solicitado') {
            if ($prestamo->libro->stock > 0) {
                $fechaRecoger = date('Y-m-d', strtotime('+2 days'));

                $prestamo->update([
                    'estado' => 'Aprobado',
                    'fecha_recoger' => $fechaRecoger
                ]);

                return back()->with(
                    'success',
                    'Solicitud aprobada. El lector tiene hasta el ' . $fechaRecoger . ' para recogerlo.'
                );
            }
        }

        return back();
    }

    public function rechazar(Prestamo $prestamo)
    {
        if (!$this->esPersonal()) {
            abort(403);
        }

        if ($prestamo->estado == 'Solicitado') {
            $prestamo->update([
                'estado' => 'Rechazado'
            ]);

            return back()->with('success', 'Solicitud rechazada.');
        }

        return back();
    }

    public function entregar(Prestamo $prestamo)
    {
        if (!$this->esPersonal()) {
            abort(403);
        }

        if ($prestamo->estado == 'Aprobado') {
            $prestamo->update([
                'estado' => 'Prestado',
                'fecha_prestamo' => date('Y-m-d'),
                'fecha_limite' => date('Y-m-d', strtotime('+7 days'))
            ]);

            $prestamo->libro->decrement('stock');

            return back()->with(
                'success',
                'Libro entregado. El préstamo ha comenzado.'
            );
        }

        return back();
    }

    public function generarComprobante(Prestamo $prestamo)
    {
        if (
            !$this->esPersonal() &&
            $prestamo->lector->email !== auth()->user()->email
        ) {
            abort(403);
        }

        $pdf = Pdf::loadView('pdf.comprobante', compact('prestamo'));

        return $pdf->download(
            'Comprobante_Prestamo_' . $prestamo->id . '.pdf'
        );
    }

    public function reportePdf()
    {
        if (!$this->esPersonal()) {
            abort(403);
        }

        $prestamos = Prestamo::where('estado', 'Prestado')
            ->with(['libro', 'lector'])
            ->get();

        $pdf = Pdf::loadView(
            'pdf.reporte-prestamos',
            compact('prestamos')
        );

        return $pdf->download(
            'Reporte_Prestamos_' . date('Y-m-d') . '.pdf'
        );
    }

    public function reporteVencidos()
    {
        if (!$this->esPersonal()) {
            abort(403);
        }

        $hoy = date('Y-m-d');

        $vencidos = Prestamo::where('estado', 'Prestado')
            ->where('fecha_limite', '<', $hoy)
            ->with(['libro', 'lector'])
            ->get();

        $pdf = Pdf::loadView(
            'pdf.reporte-vencidos',
            compact('vencidos', 'hoy')
        );

        return $pdf->download(
            'Reporte_Morosos_' . $hoy . '.pdf'
        );
    }
}
