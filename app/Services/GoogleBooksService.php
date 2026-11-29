<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Aísla las consultas HTTP a Google Books y traduce fallos del proveedor a errores de la aplicación.
 */
class GoogleBooksService
{
    /**
     * Consulta volúmenes por texto o ISBN usando páginas de veinte resultados desde la página cero.
     *
     * @throws HttpException Si la búsqueda no está configurada o el proveedor no está disponible.
     * @return array<string, mixed>
     */
    public function search(string $query, int $page = 0): array
    {
        $query = trim($query);
        $compact = preg_replace('/[\s-]+/', '', $query);
        $isIsbn = preg_match('/^(?:\d{13}|\d{9}[\dXx])$/', $compact);
        return $this->request('volumes', [
            'q' => $isIsbn ? 'isbn:'.strtoupper($compact) : $query,
            'printType' => 'books',
            'maxResults' => 20,
            'startIndex' => $page * 20,
        ]);
    }

    /**
     * Consulta un volumen concreto codificando su identificador en la URL.
     *
     * @throws HttpException Si no se puede recuperar el volumen solicitado.
     * @return array<string, mixed>
     */
    public function find(string $volumeId): array
    {
        return $this->request('volumes/'.rawurlencode($volumeId));
    }

    /**
     * Envía la consulta con tiempos máximos y reintentos para fallos temporales del proveedor.
     *
     * @param array<string, mixed> $parameters Parámetros enviados al proveedor bibliográfico.
     * @throws HttpException Si falta la configuración, el volumen no existe o el proveedor no responde correctamente.
     * @return array<string, mixed>
     */
    private function request(string $path, array $parameters = []): array
    {
        $key = config('services.google_books.key');
        if (! $key) {
            throw new HttpException(503, 'La búsqueda de libros no está configurada.');
        }
        try {
            $response = Http::acceptJson()->connectTimeout(5)->timeout(15)
                ->retry(3, 1000, function (\Exception $exception): bool {
                    return $exception instanceof ConnectionException
                        || ($exception instanceof RequestException
                            && in_array($exception->response->status(), [500, 502, 503, 504], true));
                }, throw: false)
                ->get('https://www.googleapis.com/books/v1/'.$path, [
                    ...$parameters, 'key' => $key,
                ]);
        } catch (ConnectionException) {
            throw new HttpException(503, 'No pudimos conectar con Google Books.');
        }
        if ($response->status() === 404) {
            throw new HttpException(422, 'El libro no está disponible en Google Books.');
        }
        if (! $response->successful() || ! is_array($response->json())) {
            throw new HttpException(503, 'Google Books no está disponible. Probá más tarde.');
        }
        return $response->json();
    }
}