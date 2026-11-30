@extends('layouts.app')

@section('title', 'Nuevo Préstamo')

@section('content')

<style>
    .book-option {
        cursor: pointer;
        border: 2px solid #e5e0d5;
        border-radius: 12px;
        padding: 12px;
        height: 100%;
        transition: .2s;
        background: #fff;
    }

    .book-option:hover {
        border-color: #145A45;
        transform: translateY(-3px);
    }

    .book-option.selected {
        border-color: #145A45;
        background: #f0f7f3;
    }

    .book-option img,
    .book-placeholder {
        width: 100px;
        height: 145px;
        object-fit: cover;
        border-radius: 7px;
        margin: 0 auto 10px;
        box-shadow: 0 3px 8px rgba(0,0,0,.15);
    }

    .book-placeholder {
        display: flex;
        align-items: center;
        justify-content: center;
        flex-direction: column;
        background: #e9e2d5;
        color: #145A45;
    }

    .book-placeholder i {
        font-size: 38px;
    }

    .book-title {
        font-weight: 600;
        color: #493729;
        font-size: 14px;
    }
</style>

<div class="row justify-content-center">
    <div class="col-md-10">

        <div class="card shadow-sm">
            <div class="card-header text-white" style="background:#145A45;">
                <h4 class="mb-0">Registrar Préstamo de Libro</h4>
            </div>

            <div class="card-body">

                <form action="{{ route('prestamos.store') }}" method="POST">
                    @csrf

                    <div class="mb-4">
                        <label class="form-label fw-bold">Seleccionar Libro (Solo con stock):</label>

                        <input type="hidden" name="libro_id" id="libro_id" required>

                        <div class="row g-3">
                            @foreach($libros as $libro)
                                <div class="col-6 col-md-4 col-lg-3">
                                    <div class="book-option text-center"
                                         onclick="seleccionarLibro({{ $libro->id }}, this)">

                                        @if($libro->isbn)
                                            <img
                                                src="https://covers.openlibrary.org/b/isbn/{{ str_replace('-', '', $libro->isbn) }}-M.jpg"
                                                alt="Portada de {{ $libro->titulo }}"
                                                onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';"
                                            >
                                        @else
                                            <div class="book-placeholder">
                                                <i class="bi bi-book"></i>
                                                <small>Sin portada</small>
                                            </div>
                                        @endif

                                        @if($libro->isbn)
                                            <div class="book-placeholder" style="display:none;">
                                                <i class="bi bi-book"></i>
                                                <small>Sin portada</small>
                                            </div>
                                        @endif

                                        <div class="book-title">{{ $libro->titulo }}</div>

                                        <small class="text-muted">
                                            Stock: {{ $libro->stock }}
                                        </small>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Seleccionar Lector:</label>

                        <select name="lector_id" class="form-select" required>
                            <option value="">Seleccione un lector...</option>
                            @foreach($lectores as $lector)
                                <option value="{{ $lector->id }}">
                                    {{ $lector->nombre }} {{ $lector->apellido }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-bold">Fecha de Préstamo:</label>
                        <input
                            type="date"
                            name="fecha_prestamo"
                            class="form-control"
                            value="{{ date('Y-m-d') }}"
                            required
                        >
                    </div>

                    <button type="submit" class="btn btn-success">
                        Registrar Préstamo
                    </button>

                    <a href="{{ route('prestamos.index') }}" class="btn btn-secondary">
                        Cancelar
                    </a>

                </form>
            </div>
        </div>
    </div>
</div>

<script>
    function seleccionarLibro(id, elemento) {
        document.getElementById('libro_id').value = id;

        document.querySelectorAll('.book-option').forEach(function(card) {
            card.classList.remove('selected');
        });

        elemento.classList.add('selected');
    }
</script>

@endsection
```