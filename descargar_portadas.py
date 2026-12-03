
import os
import re
import time
import requests

CARPETA = "public/images/libros"

# ISBN original: se utiliza para nombrar el archivo como lo espera Laravel.
# ISBN de búsqueda: se utiliza para localizar una edición que tenga portada.

libros = [
    ("El Resplandor", "Stephen King", "9788497594110", "9788497594110"),
    ("Fahrenheit 451", "Ray Bradbury", "9788445076660", "9788445076660"),
    ("2001: Odisea en el Espacio", "Arthur C. Clarke", "9788497345391", "9788497599290"),
    ("El Viejo y el Mar", "Ernest Hemingway", "9788437604301", "9788437604301"),
    ("Orgullo y Prejuicio", "Jane Austen", "9788491051299", "9788491051299"),
    ("Fundación", "Isaac Asimov", "9788497931626", "9788497931626"),
    ("Rebelión en la Granja", "George Orwell", "9788499891467", "9788499891467"),
    ("It", "Stephen King", "9788497594111", "9788497594111"),
    ("La Vuelta al Mundo en 80 Días", "Julio Verne", "9788497941557", "9788446028192"),
    ("Crónicas Marcianas", "Ray Bradbury", "9788445076661", "9788445076661"),
    ("El Fin de la Infancia", "Arthur C. Clarke", "9788497345392", "9788497345392"),
    ("Adiós a las Armas", "Ernest Hemingway", "9788437604302", "9788437604302"),
    ("Sentido y Sensibilidad", "Jane Austen", "9788491051300", "9788491051300"),
    ("El Silmarillion", "J.R.R. Tolkien", "9788445071780", "9788445071780"),
    ("El Hombre Bicentenario", "Isaac Asimov", "9788497931627", "9788497931627"),
    ("Hacia la Fundación", "Isaac Asimov", "9788497931628", "9788497931628"),
    ("Diez Negritos", "Agatha Christie", "9788497931596", "9788497931596")
]

os.makedirs(CARPETA, exist_ok=True)

sesion = requests.Session()
sesion.headers.update({
    "User-Agent": "BibliotecaEscolarLocal/1.0"
})


def buscar_portada(isbn, titulo, autor):
    # Primero intenta localizar la edición mediante el ISBN alternativo.
    consultas = [
        f"isbn:{isbn}",
        f'title:"{titulo}" AND author:"{autor}"'
    ]

    for consulta in consultas:
        parametros = {
            "q": consulta,
            "fields": "title,author_name,cover_i",
            "limit": 10
        }

        respuesta = sesion.get(
            "https://openlibrary.org/search.json",
            params=parametros,
            timeout=25
        )
        respuesta.raise_for_status()

        resultados = respuesta.json().get("docs", [])

        for resultado in resultados:
            portada_id = resultado.get("cover_i")

            if portada_id:
                return portada_id

        time.sleep(1)

    return None


print("Buscando las portadas pendientes...\n")

descargadas = 0
no_encontradas = []

for titulo, autor, isbn_original, isbn_busqueda in libros:

    isbn_archivo = re.sub(r"[^0-9Xx]", "", isbn_original)
    archivo = os.path.join(CARPETA, isbn_archivo + ".jpg")

    # No vuelve a descargar las portadas que ya existen.
    if os.path.exists(archivo):
        print(f"YA EXISTE: {titulo}")
        continue

    try:
        portada_id = buscar_portada(
            isbn_busqueda,
            titulo,
            autor
        )

        if not portada_id:
            print(f"NO ENCONTRADA: {titulo}")
            no_encontradas.append(titulo)
            continue

        url = f"https://covers.openlibrary.org/b/id/{portada_id}-L.jpg"

        imagen = sesion.get(url, timeout=25)
        imagen.raise_for_status()

        tipo = imagen.headers.get("Content-Type", "")

        if not tipo.startswith("image/") or len(imagen.content) < 1000:
            print(f"IMAGEN NO VALIDA: {titulo}")
            no_encontradas.append(titulo)
            continue

        with open(archivo, "wb") as f:
            f.write(imagen.content)

        print(f"DESCARGADA: {titulo}")
        descargadas += 1

    except requests.RequestException as error:
        print(f"ERROR CON {titulo}: {error}")
        no_encontradas.append(titulo)

    time.sleep(1.5)


print("\n------------------------------")
print(f"Portadas nuevas descargadas: {descargadas}")
print(f"Portadas pendientes: {len(no_encontradas)}")

if no_encontradas:
    print("\nNo se encontraron estas portadas:")

    for titulo in no_encontradas:
        print("-", titulo)

print("\nProceso terminado.")
