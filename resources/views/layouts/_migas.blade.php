{{-- Migas de pan de la tienda como «píldoras»: sin subrayado, con ícono de catálogo y flechas entre niveles --}}
<style>
    .migas { display: flex; flex-wrap: wrap; align-items: center; gap: .45rem; padding: 0; margin: 0 0 1.25rem; }
    .migas .breadcrumb-item { display: flex; align-items: center; padding: 0; font-size: .95rem; }
    .migas .breadcrumb-item + .breadcrumb-item::before {
        content: ""; float: none; padding: 0; margin-right: .45rem; width: 8px; height: 8px;
        border-top: 2px solid #9cc7cb; border-right: 2px solid #9cc7cb; transform: rotate(45deg);
    }
    .migas .breadcrumb-item a {
        display: inline-flex; align-items: center; gap: .45rem; text-decoration: none;
        color: #0b5f69; font-weight: 700; background: #fff; border: 1px solid #cde8ea;
        border-radius: 999px; padding: .4rem 1rem; box-shadow: 0 2px 6px rgba(11, 95, 105, .07);
        transition: background .2s, color .2s, transform .2s, box-shadow .2s;
    }
    .migas .breadcrumb-item a:hover, .migas .breadcrumb-item a:focus-visible {
        background: linear-gradient(120deg, #2c6670, #45959b); color: #fff; border-color: transparent;
        transform: translateY(-1px); box-shadow: 0 6px 14px rgba(11, 95, 105, .22);
    }
    /* Ícono de catálogo (cuadrícula) en el primer nivel: «Todos los productos» */
    .migas .breadcrumb-item:first-child a::before {
        content: ""; width: 16px; height: 16px; flex: 0 0 16px; background: currentColor;
        -webkit-mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3E%3Crect x='1' y='1' width='6' height='6' rx='1.6'/%3E%3Crect x='9' y='1' width='6' height='6' rx='1.6'/%3E%3Crect x='1' y='9' width='6' height='6' rx='1.6'/%3E%3Crect x='9' y='9' width='6' height='6' rx='3'/%3E%3C/svg%3E") center / contain no-repeat;
                mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3E%3Crect x='1' y='1' width='6' height='6' rx='1.6'/%3E%3Crect x='9' y='1' width='6' height='6' rx='1.6'/%3E%3Crect x='1' y='9' width='6' height='6' rx='1.6'/%3E%3Crect x='9' y='9' width='6' height='6' rx='3'/%3E%3C/svg%3E") center / contain no-repeat;
    }
    /* Página en la que estás: píldora llena */
    .migas .breadcrumb-item a.migas-actual {
        background: linear-gradient(120deg, #2c6670, #45959b); color: #fff; border-color: transparent;
        box-shadow: 0 6px 16px rgba(11, 95, 105, .25); padding: .5rem 1.1rem;
    }
    .migas .migas-total {
        background: rgba(255, 255, 255, .22); border-radius: 999px; padding: .05rem .55rem; font-size: .8rem; font-weight: 800;
    }
    .migas .breadcrumb-item a:not(.migas-actual) .migas-total { background: #e3f4f5; color: #0b5f69; }
    .migas .migas-lema { color: #5f7f83; font-size: .9rem; font-weight: 600; margin-left: .35rem; }
    .migas .breadcrumb-item.active { color: #1f3b40; font-weight: 800; }
    @media (max-width: 575.98px) { .migas .migas-lema { display: none; } }
</style>
