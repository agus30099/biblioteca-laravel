<?php

namespace App\Http\Controllers;

use App\Models\Categoria;
use App\Models\Lector;
use App\Models\Libro;
use App\Models\Prestamo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        if (auth()->user()->role !== 'admin') {
            return redirect()->route('reservas.index')->with('success', 'Bienvenido a tu panel de lector.');
        }

        $filters = $request->validate([
            'limite' => ['nullable', 'integer', 'in:3,5,10'],
            'categoria_id' => ['nullable', 'integer', 'exists:categorias,id'],
        ]);
        $limiteGrafico = (int) ($filters['limite'] ?? 5);
        $categoriaSeleccionada = $filters['categoria_id'] ?? '';

        $totalLibros = Libro::sum('stock');
        $totalLectores = Lector::count();
        $prestamosActivos = Prestamo::where('estado', 'Prestado')->count();
        $ultimosPrestamos = Prestamo::with(['libro', 'lector'])->latest()->take(5)->get();

        $librosMasPrestados = Prestamo::select('libro_id', DB::raw('count(*) as total'))
            ->when($categoriaSeleccionada, function ($query, $categoriaId) {
                $query->whereHas('libro', function ($query) use ($categoriaId) {
                    $query->where('categoria_id', $categoriaId);
                });
            })
            ->groupBy('libro_id')
            ->orderByDesc('total')
            ->take($limiteGrafico)
            ->with('libro')
            ->get();

        $titulosGrafico = $librosMasPrestados->pluck('libro.titulo');
        $cantidadesGrafico = $librosMasPrestados->pluck('total');
        $categorias = Categoria::orderBy('nombre')->get();

        return view('dashboard', compact(
            'totalLibros',
            'totalLectores',
            'prestamosActivos',
            'ultimosPrestamos',
            'titulosGrafico',
            'cantidadesGrafico',
            'categorias',
            'limiteGrafico',
            'categoriaSeleccionada'
        ));
    }
}
