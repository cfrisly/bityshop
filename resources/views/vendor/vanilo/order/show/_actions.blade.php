{{--
    Copia de vanilo::order.show._actions SIN el menú «Actualizar estado»: el pedido avanza solo en orden,
    con el panel «Envío y entrega» (App\Support\Entregas). Original: vendor/vanilo/admin/src/resources/views/order/show/_actions.blade.php
--}}
@can('delete orders')
    {!! Form::open(['route' => ['vanilo.admin.order.destroy', $order], 'method' => 'DELETE', 'class' => "d-inline"]) !!}
    <x-appshell::button variant="outline-danger" :title="__('Delete order')" icon="delete" size="sm" />
    {!! Form::close() !!}<span class="border-end border-secondary mx-2"></span>&nbsp;
@endcan

@can('view orders')
    <x-appshell::button variant="outline-secondary" :href="route('vanilo.admin.order.show', $order) . '?print=1'" size="sm">
        {{ __('Print') }}
    </x-appshell::button>
@endcan
