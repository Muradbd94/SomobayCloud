<!DOCTYPE html>
<html lang="{{ $language }}" @class(['dark' => request()->cookie('appearance') === 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ __('interface.help', [], $language) }} · {{ config('app.name') }}</title>
        <link rel="icon" href="{{ route('society-media.show', 'favicon') }}" sizes="any">
        @fonts
        @vite('resources/css/app.css')
    </head>
    <body class="min-h-screen bg-background font-sans text-foreground antialiased">
        <header class="border-b bg-card">
            <nav class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-2 px-4 py-3 sm:px-6" aria-label="{{ __('interface.help', [], $language) }}">
                <a href="{{ route(auth()->check() ? 'dashboard' : 'home') }}" class="inline-flex min-h-12 items-center rounded-lg px-2 font-semibold text-primary hover:bg-accent">{{ config('app.name') }}</a>
                <div class="flex gap-2">
                    @foreach (['bn' => 'বাংলা', 'en' => 'English'] as $code => $label)
                        <a href="{{ route('help', $code) }}" lang="{{ $code }}" hreflang="{{ $code }}" @if ($code === $language) aria-current="page" @endif
                            class="inline-flex min-h-12 items-center rounded-lg border px-3 text-sm font-medium hover:bg-accent aria-[current=page]:bg-accent aria-[current=page]:text-primary">{{ $label }}</a>
                    @endforeach
                </div>
            </nav>
        </header>
        <main class="mx-auto max-w-5xl px-4 py-6 sm:px-6 sm:py-10">
            <article class="space-y-4 leading-relaxed wrap-anywhere [&_h1]:text-3xl [&_h1]:font-semibold [&_h2]:mt-10 [&_h2]:border-b [&_h2]:pb-2 [&_h2]:text-xl [&_h2]:font-semibold [&_h3]:mt-6 [&_h3]:text-lg [&_h3]:font-semibold [&_ol]:list-decimal [&_ol]:space-y-2 [&_ol]:ps-6 [&_ul]:list-disc [&_ul]:space-y-2 [&_ul]:ps-6 [&_table]:w-full [&_table]:rounded-xl [&_table]:bg-card [&_table]:text-sm [&_td]:border [&_td]:border-border [&_td]:p-2 [&_td]:align-top [&_th]:border [&_th]:border-border [&_th]:bg-muted [&_th]:p-2 [&_th]:text-start">
                {!! $guide !!}
            </article>
        </main>
    </body>
</html>
