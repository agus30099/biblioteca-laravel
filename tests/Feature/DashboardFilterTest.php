<?php

namespace Tests\Feature;

use App\Models\Categoria;
use App\Models\Lector;
use App\Models\Libro;
use App\Models\Prestamo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardFilterTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_filter_top_books_by_category_and_limit(): void
    {
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => 'password',
            'role' => 'admin',
        ]);
        $lector = Lector::create([
            'nombre' => 'Lector',
            'apellido' => 'Prueba',
            'email' => 'lector@example.com',
        ]);
        $categoria = Categoria::create(['nombre' => 'Novela']);
        $otraCategoria = Categoria::create(['nombre' => 'Historia']);

        foreach ([
            ['Libro 1', $categoria, 4],
            ['Libro 2', $categoria, 3],
            ['Libro 3', $categoria, 2],
            ['Libro 4', $categoria, 1],
            ['Libro de Historia', $otraCategoria, 8],
        ] as [$titulo, $categoriaLibro, $cantidad]) {
            $libro = Libro::create([
                'titulo' => $titulo,
                'isbn' => '978' . str_pad((string) random_int(1, 9999999999), 10, '0', STR_PAD_LEFT),
                'stock' => 1,
                'categoria_id' => $categoriaLibro->id,
            ]);

            for ($i = 0; $i < $cantidad; $i++) {
                Prestamo::create([
                    'libro_id' => $libro->id,
                    'lector_id' => $lector->id,
                    'fecha_prestamo' => now()->toDateString(),
                    'fecha_limite' => now()->addWeek()->toDateString(),
                    'estado' => 'Devuelto',
                ]);
            }
        }

        $response = $this->actingAs($admin)->get(route('dashboard', [
            'limite' => 3,
            'categoria_id' => $categoria->id,
        ]));

        $response->assertOk()
            ->assertViewHas('limiteGrafico', 3)
            ->assertViewHas('titulosGrafico', function ($titulos) {
                return $titulos->all() === ['Libro 1', 'Libro 2', 'Libro 3'];
            });
    }
}
