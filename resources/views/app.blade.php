<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'light') === 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">

        <style>
            html { color-scheme: light; background: #f4f7f6; }
            html.dark { color-scheme: dark; background: #101b17; }
        </style>

        <link rel="icon" href="{{ route('society-media.show', 'favicon') }}" sizes="any">
        <link rel="apple-touch-icon" href="{{ route('society-media.show', 'touch_icon') }}">

        @fonts

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ config('app.name', 'Laravel') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
        <span class="sr-only" role="status" aria-atomic="true" data-page-loader-status></span>
        <div class="page-loader" data-page-loader data-bn="{{ __('interface.loading_page', [], 'bn') }}" data-en="{{ __('interface.loading_page', [], 'en') }}" aria-hidden="true" hidden>
            <span data-page-loader-label></span>
        </div>
        <template data-page-loader-image>
            <span class="page-loader-mark" data-page-loader-art>
                <picture>
                    <source media="(prefers-reduced-motion: reduce)" srcset="{{ asset('images/cooperative-loader.jpg') }}">
                    <img src="{{ route('society-media.show', 'loader') }}" alt="" width="44" height="44">
                </picture>
            </span>
        </template>
    </body>
</html>
