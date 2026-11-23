{{-- Formulario de rol: permisos agrupados por sección y en español (App\Support\NombresPermisos) --}}
<div class="mb-4">
    <x-appshell::floating-label :label="__('Name of the role')">
        {{ Form::text('name', null, [
                'class' => 'form-control form-control-lg' . ($errors->has('name') ? ' is-invalid' : ''),
                'placeholder' => __('Name of the role')
            ])
        }}
        @if ($errors->has('name'))
            <div class="invalid-feedback">{{ $errors->first('name') }}</div>
        @endif
    </x-appshell::floating-label>
</div>

<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
    <input type="search" class="form-control" style="max-width:320px" placeholder="{{ __('Buscar sección (ej. cuentas, pedidos)') }}" oninput="
        const q = this.value.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
        document.querySelectorAll('[data-seccion-permisos]').forEach(el => el.style.display = el.dataset.seccionPermisos.includes(q) ? '' : 'none');">
    <span class="small text-muted">{{ __('Marca lo que este rol puede hacer en cada sección.') }}</span>
</div>

<div class="row g-3 mb-4">
    @foreach(\App\Support\NombresPermisos::agrupar($permissions) as $recurso => $grupo)
        @php $buscar = \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($grupo['nombre'] . ' ' . $recurso)); @endphp
        <div class="col-12 col-md-6 col-xl-4" data-seccion-permisos="{{ $buscar }}">
            <div class="border rounded-3 p-3 h-100 {{ $recurso === 'bank accounts' ? 'border-warning' : '' }}">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <strong>{{ $grupo['nombre'] }}</strong>
                    <button type="button" class="btn btn-link btn-sm p-0" onclick="
                        const cajas = this.closest('[data-seccion-permisos]').querySelectorAll('input[type=checkbox]');
                        const marcar = [...cajas].some(c => !c.checked);
                        cajas.forEach(c => c.checked = marcar);">{{ __('Todo / nada') }}</button>
                </div>
                @foreach($grupo['permisos'] as [$permission, $etiqueta])
                    <div class="form-check form-switch">
                        {{ Form::checkbox("permissions[{$permission->name}]", 1, $role->hasPermissionTo($permission), ['class' => 'form-check-input', 'role' => 'switch', 'id' => '__permission_' . $permission->id]) }}
                        <label class="form-check-label" for="__permission_{{ $permission->id }}" title="{{ $permission->name }}">{{ $etiqueta }}</label>
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach

    @if ($errors->has('permissions'))
        <div class="col-12">
            <input type="text" hidden class="form-control is-invalid">
            <div class="invalid-feedback">{{ $errors->first('permissions') }}</div>
        </div>
    @endif
</div>
