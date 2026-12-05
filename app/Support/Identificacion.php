<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Documento de identidad de los vendedores (respaldo legal ante estafas o productos ilícitos).
 * - DPI: se comprueba el CUI (dígito verificador, departamento y municipio).
 * - Pasaporte: letras y números, con el país que lo emitió.
 * - El número se guarda cifrado; para no repetir un documento en otra cuenta se compara una huella (hash).
 * - Las fotos se guardan cifradas en un disco privado: solo el personal con permiso las puede ver.
 */
class Identificacion
{
    public const DISCO = 'local';

    public const TIPOS = ['dpi' => 'DPI', 'pasaporte' => 'Pasaporte'];

    /** Municipios por departamento (01 Guatemala … 22 Jutiapa) */
    private const MUNICIPIOS = [17, 8, 16, 16, 13, 14, 19, 8, 24, 21, 9, 30, 32, 21, 8, 17, 14, 5, 11, 11, 7, 17];

    /** Texto que el vendedor acepta (se guarda tal cual con la fecha y la IP) */
    public static function declaracion(): string
    {
        return __('Declaro bajo juramento que los datos y el documento de identidad que presento son verdaderos y míos; que los productos que ofreceré son de procedencia lícita, no son robados, falsificados ni prohibidos por la ley; y acepto que :tienda conserve mis datos y los comparta con las autoridades competentes si lo requieren o si se presenta una denuncia, y que pueda iniciar las acciones legales correspondientes.', ['tienda' => config('app.name')]);
    }

    public static function normalizar(string $tipo, ?string $numero): string
    {
        $numero = (string) $numero;

        return $tipo === 'dpi' ? preg_replace('/\D/', '', $numero) : Str::upper(preg_replace('/[^A-Za-z0-9]/', '', $numero));
    }

    public static function dpiValido(string $cui): bool
    {
        if (!preg_match('/^\d{13}$/', $cui)) {
            return false;
        }
        $numero = substr($cui, 0, 8);
        $verificador = (int) $cui[8];
        $depto = (int) substr($cui, 9, 2);
        $muni = (int) substr($cui, 11, 2);
        if ($depto < 1 || $depto > count(self::MUNICIPIOS) || $muni < 1 || $muni > self::MUNICIPIOS[$depto - 1]) {
            return false;
        }
        $total = 0;
        for ($i = 0; $i < 8; $i++) {
            $total += (int) $numero[$i] * ($i + 2);
        }

        return $total % 11 === $verificador;
    }

    public static function pasaporteValido(string $numero): bool
    {
        return (bool) preg_match('/^[A-Z0-9]{5,20}$/', $numero);
    }

    /** Huella para saber si el documento ya existe en otra cuenta, sin guardar el número a la vista */
    public static function huella(string $tipo, string $numeroNormalizado): string
    {
        return hash_hmac('sha256', $tipo . '|' . $numeroNormalizado, (string) config('app.key'));
    }

    /** «DPI •••• 0101» */
    public static function enmascarado(?string $tipo, ?string $numero): string
    {
        if (!$tipo || !$numero) {
            return '—';
        }

        return (self::TIPOS[$tipo] ?? $tipo) . ' •••• ' . substr($numero, -4);
    }

    /** «2345 67890 0101» */
    public static function formato(?string $tipo, ?string $numero): string
    {
        if ($tipo === 'dpi' && preg_match('/^(\d{4})(\d{5})(\d{4})$/', (string) $numero, $m)) {
            return "$m[1] $m[2] $m[3]";
        }

        return (string) $numero;
    }

    /** Guarda la foto cifrada; devuelve la ruta */
    public static function guardarFoto(UploadedFile $archivo, int $vendedorId, string $lado): string
    {
        $ruta = 'vendedores/' . $vendedorId . '/' . $lado . '-' . Str::random(24) . '.enc';
        Storage::disk(self::DISCO)->put($ruta, Crypt::encrypt([
            'mime' => $archivo->getMimeType(),
            'datos' => base64_encode($archivo->get()),
        ]));

        return $ruta;
    }

    /** [mime, bytes] de la foto o null si no existe */
    public static function leerFoto(?string $ruta): ?array
    {
        if (!$ruta || !Storage::disk(self::DISCO)->exists($ruta)) {
            return null;
        }
        $contenido = Crypt::decrypt(Storage::disk(self::DISCO)->get($ruta));

        return [$contenido['mime'], base64_decode($contenido['datos'])];
    }

    public static function borrarFoto(?string $ruta): void
    {
        if ($ruta) {
            Storage::disk(self::DISCO)->delete($ruta);
        }
    }
}
