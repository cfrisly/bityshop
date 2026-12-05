<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Admin → Tienda → Banners de inicio (permisos «banners», por defecto Superusuario y Admin) */
class BannerController extends Controller
{
    public function index()
    {
        $banners = Banner::orderBy('posicion')->orderBy('orden')->orderByDesc('id')->get();

        return view('admin.banner.index', ['grupos' => $banners->groupBy('posicion')]);
    }

    public function create(Request $request)
    {
        $posicion = array_key_exists($request->query('posicion'), Banner::POSICIONES) ? $request->query('posicion') : Banner::PRINCIPAL;

        return view('admin.banner.create', ['banner' => new Banner(['activo' => true, 'posicion' => $posicion, 'orden' => (int) Banner::where('posicion', $posicion)->max('orden') + 1])]);
    }

    public function store(Request $request)
    {
        $data = $this->validar($request, true);
        $data['imagen'] = $request->file('imagen')->store('banners', 'public');
        $banner = Banner::create($data + ['created_by' => $request->user()->id, 'updated_by' => $request->user()->id]);
        flash()->success(__('Banner «:titulo» guardado.', ['titulo' => $banner->titulo]));

        return redirect()->route('tienda.admin.banner.index');
    }

    public function edit(Banner $banner)
    {
        return view('admin.banner.edit', ['banner' => $banner]);
    }

    public function update(Request $request, Banner $banner)
    {
        $data = $this->validar($request, false);
        $anterior = null;
        if ($request->hasFile('imagen')) {
            $anterior = $banner->imagen;
            $data['imagen'] = $request->file('imagen')->store('banners', 'public');
        }
        $banner->update($data + ['updated_by' => $request->user()->id]);
        if ($anterior) {
            Storage::disk('public')->delete($anterior);
        }
        flash()->success(__('Banner «:titulo» actualizado.', ['titulo' => $banner->titulo]));

        return redirect()->route('tienda.admin.banner.index');
    }

    public function destroy(Banner $banner)
    {
        Storage::disk('public')->delete($banner->imagen);
        $banner->delete();
        flash()->info(__('Banner «:titulo» eliminado.', ['titulo' => $banner->titulo]));

        return redirect()->route('tienda.admin.banner.index');
    }

    private function validar(Request $request, bool $nuevo): array
    {
        $request->merge(['enlace' => trim((string) $request->input('enlace')) ?: null]);
        $data = $request->validate([
            'titulo' => ['required', 'string', 'max:120'],
            // Sin SVG: puede llevar código
            'imagen' => ['bail', $nuevo ? 'required' : 'nullable', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:4096'],
            'enlace' => ['nullable', 'string', 'max:500', 'regex:#^(/(?!/)|https?://)#i'],
            'posicion' => ['required', Rule::in(array_keys(Banner::POSICIONES))],
            'orden' => ['nullable', 'integer', 'min:0', 'max:999'],
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
        ], [
            'imagen.required' => __('Sube la imagen del banner.'),
            'imagen.mimes' => __('La imagen debe ser JPG, PNG, WEBP o GIF (SVG no se acepta por seguridad).'),
            'imagen.max' => __('La imagen puede pesar hasta 4 MB.'),
            'enlace.regex' => __('El enlace debe empezar con / (una página de la tienda, ej. /shop/ofertas) o con https://'),
            'hasta.after_or_equal' => __('La fecha final no puede ser antes de la inicial.'),
        ], [
            'titulo' => __('título'), 'enlace' => __('enlace'), 'posicion' => __('posición'), 'orden' => __('orden'),
            'desde' => __('desde'), 'hasta' => __('hasta'),
        ]);
        unset($data['imagen']);
        $data['orden'] = (int) ($data['orden'] ?? 0);
        $data['activo'] = $request->boolean('activo');
        $data['desde'] = $request->filled('desde') ? Carbon::parse($request->input('desde'))->startOfDay() : null;
        $data['hasta'] = $request->filled('hasta') ? Carbon::parse($request->input('hasta'))->endOfDay() : null;

        return $data;
    }
}
