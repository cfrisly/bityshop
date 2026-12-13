<?php
use App\Http\Controllers\OrderController;

Route::get('/', 'ProductController@index');

// Registro con verificación de correo (ruta /email/verify)
Auth::routes(['verify' => true]);
// Iniciar sesión / registrarse con Google
Route::name('login.google')->middleware('guest')->get('auth/google', [\App\Http\Controllers\Auth\GoogleLoginController::class, 'redirect']);
Route::name('login.google.callback')->middleware(['guest', 'throttle:20,1'])->get('auth/google/regreso', [\App\Http\Controllers\Auth\GoogleLoginController::class, 'callback']);
// Iniciar sesión / registrarse con Facebook
Route::name('login.facebook')->middleware('guest')->get('auth/facebook', [\App\Http\Controllers\Auth\FacebookLoginController::class, 'redirect']);
Route::name('login.facebook.callback')->middleware(['guest', 'throttle:20,1'])->get('auth/facebook/regreso', [\App\Http\Controllers\Auth\FacebookLoginController::class, 'callback']);
// La página "Verifica tu correo" pregunta aquí si ya se verificó (para pasar sola a Mi cuenta)
Route::get('email/verify/estado', [\App\Http\Controllers\Auth\VerificationController::class, 'status'])->name('verification.status');

Route::post('/direcciones', 'AddressController@store')->name('addresses.store');
Route::put('/direcciones/{id}', 'AddressController@update')->name('addresses.update');
Route::delete('/direcciones/{id}', 'AddressController@destroy')->name('addresses.destroy');
Route::post('/direcciones/{id}/predeterminada', 'AddressController@makeDefault')->name('addresses.default');
Route::post('/favoritos/{id}', 'FavoriteController@toggle')->name('favorites.toggle');

Route::post('/orders/{id}/cancel', [
   OrderController::class,
   'cancel'
])->name('orders.cancel');

// Comprobantes de transferencia (Mi cuenta → Mis pedidos)
Route::post('/pedidos/{id}/comprobante', 'ComprobanteController@store')->name('orders.receipt.store');
Route::get('/comprobantes/{recibo}', 'ComprobanteController@archivo')->name('receipts.file');

Route::get('/search', 'ProductController@search')->name('product.search');

// Tarjetas de regalo
Route::get('/tarjetas-de-regalo', 'GiftCardShopController@index')->name('gift-cards.index');
Route::post('/tarjetas-de-regalo/revisar', 'GiftCardShopController@revisar')->name('gift-cards.review');
Route::post('/tarjetas-de-regalo/comprar', 'GiftCardShopController@comprar')->name('gift-cards.buy');
Route::get('/gracias/{token}', 'GraciasController@show')->name('purchase.thanks');
Route::post('/tarjetas-de-regalo/al-carrito', 'GiftCardShopController@agregarAlCarrito')->name('gift-cards.cart');
Route::get('/tarjetas-de-regalo/saldo', 'GiftCardShopController@saldo')->name('gift-cards.balance');
Route::get('/search/sugerencias', 'ProductController@suggest')->middleware('throttle:120,1')->name('product.suggest');

Route::get('/home', 'HomeController@index')->name('home');
Route::put('/perfil', 'HomeController@updateProfile')->name('profile.update');
// Mi cuenta → Vender en la tienda: solicitud para ser vendedor
Route::post('/vender/solicitud', 'SolicitudVendedorController@store')->middleware('throttle:5,1')->name('seller.request');
Route::get('/perfil/correo/{id}/{hash}', 'EmailChangeController@confirmar')->name('email.change.confirm');
Route::post('/perfil/correo/cancelar', 'EmailChangeController@cancelar')->name('email.change.cancel');

Route::group(['prefix' => 'shop', 'as' => 'product.'], function() {
   Route::get('index', 'ProductController@index')->name('index');
   Route::get('ofertas', 'ProductController@ofertas')->name('ofertas');
   Route::get('nuevo', 'ProductController@nuevo')->name('nuevo');
   Route::get('c/{taxonomyName}/{taxon}', 'ProductController@index')->name('category');
   Route::get('p/{slug}', 'ProductController@show')->name('show');
});

Route::group(['prefix' => 'cart', 'as' => 'cart.'], function() {
   Route::get('show', 'CartController@show')->name('show');
   Route::post('add/{product}', 'CartController@add')->name('add');
   Route::post('adv/{masterProductVariant}', 'CartController@addVariant')->name('add-variant');
   Route::post('update/{cart_item}', 'CartController@update')->name('update');
   Route::post('remove/{cart_item}', 'CartController@remove')->name('remove');
   Route::post('favorito/{cart_item}', 'CartController@moveToFavorites')->middleware(['auth', 'verified'])->name('favorite');
   Route::post('cupon', 'CartController@applyCoupon')->name('coupon.apply');
   Route::post('regalo', 'CartController@toggleGift')->name('gift');
   Route::post('tarjeta', 'CartController@applyGiftCard')->name('giftcard.apply');
   Route::post('tarjeta/{code}/monto', 'CartController@giftCardAmount')->name('giftcard.amount');
   Route::post('tarjeta/{code}/quitar', 'CartController@removeGiftCard')->name('giftcard.remove');
   Route::post('cupon/{code}/quitar', 'CartController@removeCoupon')->name('coupon.remove');
});

Route::group(['prefix' => 'checkout', 'as' => 'checkout.', 'middleware' => 'verificado.si.cliente'], function() {
   Route::get('show', 'CheckoutController@show')->name('show');
   Route::post('submit', 'CheckoutController@submit')->name('submit');
});

Route::group(['prefix' => 'payment/eup', 'as' => 'payment.euplatesc.return.'], function() {
   Route::post('frontend', 'EuplatescReturnController@frontend')->name('frontend');
   Route::post('silent', 'EuplatescReturnController@silent')->name('silent');
});

Route::group(['prefix' => 'payment/netopia', 'as' => 'payment.netopia.'], function() {
   Route::post('confirm', 'NetopiaReturnController@confirm')->name('confirm');
   Route::get('return', 'NetopiaReturnController@return')->name('return');
});

Route::group(['prefix' => 'payment/paypal', 'as' => 'payment.paypal.'], function() {
   Route::get('return', 'PaypalReturnController@return')->name('return');
   Route::get('cancel', 'PaypalReturnController@cancel')->name('cancel');
   Route::any('webhook', 'PaypalReturnController@webhook')->name('webhook');
});


Route::group(['prefix' => 'payment/mollie', 'as' => 'payment.mollie.'], function() {
   Route::get('{paymentId}/return', 'MollieController@return')->name('return');
   Route::post('webhook', 'MollieController@webhook')->name('webhook');
});

Route::group(['prefix' => 'payment/adyen', 'as' => 'payment.adyen.'], function() {
   Route::post('{paymentId}/submit', 'AdyenController@submit')->name('submit');
   Route::post('webhook', 'AdyenController@webhook')->name('webhook');
});

Route::group(['prefix' => 'payment/braintree', 'as' => 'payment.braintree.'], function() {
   Route::post('{paymentId}/submit', 'BraintreeController@submit')->name('submit');
});

// Admin de la tienda (usa el panel de AppShell y sus permisos)
Route::group(['prefix' => 'admin', 'as' => 'tienda.admin.', 'middleware' => ['auth', 'acl']], function () {
   Route::resource('logo', \App\Http\Controllers\Admin\LogoController::class)->except('show');
   // Banners de la página de inicio: permisos "banners"
   Route::resource('banner', \App\Http\Controllers\Admin\BannerController::class)->except('show');
   Route::resource('gift-card', \App\Http\Controllers\Admin\GiftCardController::class)->only(['index', 'create', 'store', 'show']);
   // Cuentas bancarias: solo con los permisos "bank accounts" (rol gerente)
   Route::resource('personal-coupon', \App\Http\Controllers\Admin\PersonalCouponController::class)->only(['index', 'create', 'store', 'show']);
   Route::resource('bank-account', \App\Http\Controllers\Admin\BankAccountController::class)->except('show');
   // Vendedores: permisos "sellers" por acción (configurables por rol; por defecto Superusuario y Admin)
   Route::resource('seller', \App\Http\Controllers\Admin\SellerController::class)->only(['index', 'show', 'edit', 'update']);
});

// Correo por Gmail con tokens (OAuth): solo el superusuario (ver GoogleMailController)
Route::group(['prefix' => 'admin/correo-gmail', 'as' => 'tienda.admin.google-mail.', 'middleware' => ['auth']], function () {
   // Route::name() antes del verbo: así el nombre existe al armar el menú del admin
   Route::name('index')->get('/', [\App\Http\Controllers\Admin\GoogleMailController::class, 'index']);
   Route::name('connect')->post('conectar', [\App\Http\Controllers\Admin\GoogleMailController::class, 'connect']);
   Route::name('callback')->get('regreso', [\App\Http\Controllers\Admin\GoogleMailController::class, 'callback']);
   Route::name('disconnect')->post('desconectar', [\App\Http\Controllers\Admin\GoogleMailController::class, 'disconnect']);
   Route::name('test')->middleware('throttle:5,1')->post('probar', [\App\Http\Controllers\Admin\GoogleMailController::class, 'test']);
});

// Tarjetas de regalo: autorizar/rechazar solo con el permiso de gerente; anular con permiso de edición
Route::group(['prefix' => 'admin', 'as' => 'tienda.admin.', 'middleware' => ['auth']], function () {
   // Tablero: indicadores y gráficas en vivo (permiso «view dashboard», configurable por rol)
   Route::get('tablero', [\App\Http\Controllers\Admin\TableroController::class, 'index'])->middleware('acl:view dashboard')->name('tablero');
   Route::get('tablero/datos', [\App\Http\Controllers\Admin\TableroController::class, 'datos'])->middleware(['acl:view dashboard', 'throttle:120,1'])->name('tablero.datos');
   Route::post('tablero/preferencias', [\App\Http\Controllers\Admin\TableroController::class, 'preferencias'])->middleware('acl:view dashboard')->name('tablero.preferencias');
   Route::post('gift-card/{gift_card}/autorizar', [\App\Http\Controllers\Admin\GiftCardController::class, 'approve'])->middleware('acl:approve gift cards')->name('gift-card.approve');
   Route::post('gift-card/{gift_card}/rechazar', [\App\Http\Controllers\Admin\GiftCardController::class, 'reject'])->middleware('acl:approve gift cards')->name('gift-card.reject');
   // Envío y entrega del pedido (preparar, en ruta, entregado y cobrado, liquidado, cancelar)
   Route::post('pedido/{order}/entrega', [\App\Http\Controllers\Admin\EntregaController::class, 'store'])->whereNumber('order')->middleware('acl:edit orders')->name('order.entrega');
   Route::post('comprobante/{recibo}/aceptar', [\App\Http\Controllers\Admin\ComprobanteController::class, 'aceptar'])->middleware('acl:edit orders')->name('receipt.accept');
   Route::post('comprobante/{recibo}/rechazar', [\App\Http\Controllers\Admin\ComprobanteController::class, 'rechazar'])->middleware('acl:edit orders')->name('receipt.reject');
   Route::post('gift-card/{gift_card}/reenviar', [\App\Http\Controllers\Admin\GiftCardController::class, 'resend'])->middleware(['acl:edit gift cards', 'throttle:10,1'])->name('gift-card.resend');
   Route::post('personal-coupon/{personal_coupon}/autorizar', [\App\Http\Controllers\Admin\PersonalCouponController::class, 'approve'])->middleware('acl:approve personal coupons')->name('personal-coupon.approve');
   Route::post('personal-coupon/{personal_coupon}/rechazar', [\App\Http\Controllers\Admin\PersonalCouponController::class, 'reject'])->middleware('acl:approve personal coupons')->name('personal-coupon.reject');
   Route::post('personal-coupon/{personal_coupon}/cancelar', [\App\Http\Controllers\Admin\PersonalCouponController::class, 'cancel'])->middleware('acl:edit personal coupons')->name('personal-coupon.cancel');
   Route::get('seller/{seller}/documento/{lado}', [\App\Http\Controllers\Admin\SellerController::class, 'documento'])->middleware('acl:view seller identity')->name('seller.document');
   Route::post('seller/{seller}/aprobar', [\App\Http\Controllers\Admin\SellerController::class, 'approve'])->middleware('acl:approve sellers')->name('seller.approve');
   Route::post('seller/{seller}/rechazar', [\App\Http\Controllers\Admin\SellerController::class, 'reject'])->middleware('acl:approve sellers')->name('seller.reject');
   Route::post('seller/{seller}/baja', [\App\Http\Controllers\Admin\SellerController::class, 'deactivate'])->middleware('acl:deactivate sellers')->name('seller.deactivate');
   Route::post('seller/{seller}/reactivar', [\App\Http\Controllers\Admin\SellerController::class, 'reactivate'])->middleware('acl:deactivate sellers')->name('seller.reactivate');
   Route::post('gift-card/{gift_card}/anular', [\App\Http\Controllers\Admin\GiftCardController::class, 'cancel'])->middleware('acl:edit gift cards')->name('gift-card.cancel');
});
