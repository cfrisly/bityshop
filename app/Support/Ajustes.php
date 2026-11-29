<?php

namespace App\Support;

use Konekt\Gears\Defaults\SimpleSetting;
use Konekt\Gears\UI\TreeBuilder;

/**
 * Ajustes de la tienda editables en Admin → Configuración → pestaña "Tienda".
 * Se leen con setting('tienda.xxx').
 */
class Ajustes
{
    public const WHATSAPP = 'tienda.whatsapp_numero';
    public const REGALO_ACTIVO = 'tienda.regalo_activo';
    public const REGALO_COSTO = 'tienda.regalo_costo';
    public const GARANTIA = 'tienda.garantia_texto';
    public const POLITICAS = 'tienda.politicas_texto';
    public const IDIOMA = 'tienda.idioma';
    public const TARJETA_MONTOS = 'tienda.tarjeta_montos';
    public const TARJETA_MINIMO = 'tienda.tarjeta_minimo';
    public const TARJETA_MAXIMO = 'tienda.tarjeta_maximo';
    public const TARJETA_VIGENCIA = 'tienda.tarjeta_vigencia_meses';
    public const CUMPLE_TIPO = 'tienda.cumple_tipo';
    public const CUMPLE_VALOR = 'tienda.cumple_valor';
    public const CUMPLE_MINIMO = 'tienda.cumple_minimo';
    public const IDIOMA_PREDETERMINADO = 'es';

    public static function registrar($registry): void
    {
        $registry->add(new SimpleSetting(self::WHATSAPP, ''));
        $registry->add(new SimpleSetting(self::REGALO_ACTIVO, true));
        $registry->add(new SimpleSetting(self::REGALO_COSTO, '0'));
        $registry->add(new SimpleSetting(self::GARANTIA, 'Verifica las políticas de garantía de la tienda'));
        $registry->add(new SimpleSetting(self::TARJETA_MONTOS, '100, 250, 500, 1000'));
        $registry->add(new SimpleSetting(self::TARJETA_MINIMO, '50'));
        $registry->add(new SimpleSetting(self::TARJETA_MAXIMO, '5000'));
        $registry->add(new SimpleSetting(self::TARJETA_VIGENCIA, '12'));
        $registry->add(new SimpleSetting(self::CUMPLE_TIPO, 'porcentaje', fn () => self::tiposCumpleanos()));
        $registry->add(new SimpleSetting(self::CUMPLE_VALOR, '10'));
        $registry->add(new SimpleSetting(self::CUMPLE_MINIMO, '0'));
        $registry->add(new SimpleSetting(self::IDIOMA, self::IDIOMA_PREDETERMINADO, fn () => self::idiomasDisponibles()));
        $registry->add(new SimpleSetting(self::POLITICAS, 'Todos los productos son originales. Si tu producto llega con defectos de fábrica, escríbenos dentro de los primeros 7 días para cambiarlo.'));
    }

    public static function pantallaAdmin(TreeBuilder $ui): void
    {
        $ui->addRootNode('tienda', __('Tienda'))
            ->addChildNode('tienda', 'tienda_idioma', __('Idioma'))
            ->addSettingItem('tienda_idioma', ['select', ['label' => __('Idioma del sistema (tienda y administración)')]], self::IDIOMA)
            ->addChildNode('tienda', 'tienda_regalo', __('Empaque para regalo'))
            ->addSettingItem('tienda_regalo', ['checkbox', ['label' => __('Ofrecer empaque para regalo')]], self::REGALO_ACTIVO)
            ->addSettingItem('tienda_regalo', ['text', ['label' => __('Costo del empaque (Q, 0 = gratis)')]], self::REGALO_COSTO)
            ->addChildNode('tienda', 'tienda_tarjetas', __('Tarjetas de regalo'))
            ->addSettingItem('tienda_tarjetas', ['text', ['label' => __('Montos fijos para comprar, separados por coma (Q)')]], self::TARJETA_MONTOS)
            ->addSettingItem('tienda_tarjetas', ['text', ['label' => __('Monto libre: mínimo (Q, 0 = no permitir monto libre)')]], self::TARJETA_MINIMO)
            ->addSettingItem('tienda_tarjetas', ['text', ['label' => __('Monto libre: máximo (Q)')]], self::TARJETA_MAXIMO)
            ->addSettingItem('tienda_tarjetas', ['text', ['label' => __('Vigencia en meses desde que se activa (0 = no vence)')]], self::TARJETA_VIGENCIA)
            ->addChildNode('tienda', 'tienda_cumple', __('Cupón de cumpleaños'))
            ->addSettingItem('tienda_cumple', ['select', ['label' => __('Qué le regalamos (sirve del día anterior a 7 días después)')]], self::CUMPLE_TIPO)
            ->addSettingItem('tienda_cumple', ['text', ['label' => __('Valor: porcentaje o monto en Q (no aplica a envío gratis)')]], self::CUMPLE_VALOR)
            ->addSettingItem('tienda_cumple', ['text', ['label' => __('Compra mínima en Q (0 = sin mínimo)')]], self::CUMPLE_MINIMO)
            ->addChildNode('tienda', 'tienda_contacto', __('Contacto'))
            ->addSettingItem('tienda_contacto', ['text', ['label' => __('Número de WhatsApp con código de país (ej. 50255551234). Vacío = no se muestra')]], self::WHATSAPP)
            ->addChildNode('tienda', 'tienda_garantia', __('Garantía'))
            ->addSettingItem('tienda_garantia', ['text', ['label' => __('Texto corto de garantía (página del producto)')]], self::GARANTIA)
            ->addSettingItem('tienda_garantia', ['text', ['label' => __('Políticas de garantía (se muestran al hacer clic)')]], self::POLITICAS);
    }

    /**
     * Idiomas que se pueden elegir: inglés (el original del sistema) y cada
     * archivo de traducción que exista en resources/lang (es.json, fr.json...).
     * Para agregar otro idioma basta con crear su archivo, por ejemplo fr.json.
     */
    public static function tiposCumpleanos(): array
    {
        return ['ninguno' => __('No dar cupón'), 'porcentaje' => __('% de descuento'), 'monto' => __('Monto fijo (Q)'), 'envio_gratis' => __('Envío gratis')];
    }

    /** Tipo del cupón de cumpleaños, o null si está desactivado o mal configurado */
    public static function cumpleTipo(): ?string
    {
        $tipo = (string) setting(self::CUMPLE_TIPO);
        if (!in_array($tipo, ['porcentaje', 'monto', 'envio_gratis'], true)) {
            return null;
        }
        $valor = self::cumpleValor();
        if ($tipo === 'porcentaje' && ($valor <= 0 || $valor > 100) || $tipo === 'monto' && $valor <= 0) {
            return null;
        }

        return $tipo;
    }

    public static function cumpleValor(): float
    {
        return (float) str_replace([',', 'Q', 'q', '%', ' '], ['.', '', '', '', ''], (string) setting(self::CUMPLE_VALOR));
    }

    public static function cumpleMinimo(): ?float
    {
        $minimo = (float) str_replace([',', 'Q', 'q', ' '], ['.', '', '', ''], (string) setting(self::CUMPLE_MINIMO));

        return $minimo > 0 ? $minimo : null;
    }

    public static function idiomasDisponibles(): array
    {
        $codigos = collect(glob(lang_path('*.json')) ?: [])
            ->map(fn ($f) => pathinfo($f, PATHINFO_FILENAME))
            ->push('en')
            ->unique()
            ->sort()
            ->values();

        return $codigos->mapWithKeys(fn ($c) => [$c => self::nombreIdioma($c)])->all();
    }

    /** Idioma configurado (español si no hay ninguno o si ya no existe su archivo) */
    public static function idioma(): string
    {
        try {
            $idioma = (string) setting(self::IDIOMA);
        } catch (\Throwable $e) {
            $idioma = '';
        }

        return array_key_exists($idioma, self::idiomasDisponibles()) ? $idioma : self::IDIOMA_PREDETERMINADO;
    }

    /** Idioma guardado, leído directo de la base (sirve antes de que carguen los ajustes) */
    public static function idiomaGuardado(): string
    {
        try {
            $valor = \Illuminate\Support\Facades\DB::table('settings')->where('id', self::IDIOMA)->value('value');
        } catch (\Throwable $e) {
            $valor = null;
        }
        $valor = trim((string) $valor, '"');

        return array_key_exists($valor, self::idiomasDisponibles()) ? $valor : self::IDIOMA_PREDETERMINADO;
    }

    private static function nombreIdioma(string $codigo): string
    {
        $nombres = ['es' => 'Español', 'en' => 'English'];
        if (isset($nombres[$codigo])) {
            return $nombres[$codigo];
        }

        // Nombre del idioma en su propio idioma (ej. fr → Français)
        return class_exists(\Locale::class)
            ? mb_convert_case(\Locale::getDisplayLanguage($codigo, $codigo), MB_CASE_TITLE)
            : strtoupper($codigo);
    }

    /** Montos fijos de tarjetas de regalo (ordenados y sin repetir) */
    public static function tarjetaMontos(): array
    {
        return collect(explode(',', (string) setting(self::TARJETA_MONTOS)))
            ->map(fn ($m) => (float) str_replace([' ', 'Q', 'q'], '', $m))
            ->filter(fn ($m) => $m > 0)
            ->unique()->sort()->values()->all();
    }

    /** Mínimo del monto libre (0 = solo montos fijos) */
    public static function tarjetaMinimo(): float
    {
        return max(0.0, (float) setting(self::TARJETA_MINIMO));
    }

    public static function tarjetaMaximo(): float
    {
        return max(self::tarjetaMinimo(), (float) setting(self::TARJETA_MAXIMO));
    }

    public static function tarjetaVigenciaMeses(): int
    {
        return max(0, (int) setting(self::TARJETA_VIGENCIA));
    }

    public static function whatsapp(): ?string
    {
        $numero = preg_replace('/\D+/', '', (string) setting(self::WHATSAPP));

        return $numero !== '' ? $numero : null;
    }

    /** Costo del empaque para regalo, o null si la opción está desactivada */
    public static function regaloCosto(): ?float
    {
        if (!filter_var(setting(self::REGALO_ACTIVO), FILTER_VALIDATE_BOOLEAN)) {
            return null;
        }

        return max(0.0, (float) str_replace(',', '.', (string) setting(self::REGALO_COSTO)));
    }
}
