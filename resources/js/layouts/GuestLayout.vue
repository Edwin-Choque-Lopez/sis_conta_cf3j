<!-- [CONFIG] Layout para páginas sin sesión (login) -->
<template>
    <div class="min-h-screen flex items-center justify-center bg-base-200 p-4">
        <div class="w-full max-w-md">
            <div class="text-center mb-6">
                <h1 class="text-2xl font-bold text-primary">Campo Ferial 3 de Julio</h1>
                <p class="text-base-content/70">Sistema Contable</p>
            </div>
            <slot />
        </div>
    </div>
</template>
