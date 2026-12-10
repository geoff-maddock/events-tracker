{{--
    The outreach tabs. A tab whose route doesn't exist yet is left out.

    $active     string          todo|review|follow-ups|log|coverage|templates
    $tabCounts  array           ['review' => int, 'follow-ups' => int], shown as a badge above zero;
                                set by the view composer in ViewComposerServiceProvider
--}}
@php
    $tabs = [
        'todo' => ['To do', 'outreach.todo'],
        'review' => ['Review', 'outreach.review'],
        'follow-ups' => ['Follow-ups', 'outreach.follow-ups'],
        'log' => ['Log', 'outreach.log'],
        'coverage' => ['Coverage', 'outreach.coverage'],
        'templates' => ['Templates', 'outreach.templates.index'],
    ];
    $tabCounts = $tabCounts ?? [];
@endphp
<nav class="flex flex-wrap gap-2 mb-6" aria-label="Outreach">
    @foreach ($tabs as $key => [$label, $route])
        @if (Route::has($route))
        <a href="{{ route($route) }}" @class([
            'px-4 py-2 text-sm rounded-lg border transition-colors',
            'bg-primary text-primary-foreground border-primary' => $active === $key,
            'border-border text-muted-foreground hover:text-foreground' => $active !== $key,
        ]) @if ($active === $key) aria-current="page" @endif>
            {{ $label }}
            @if (($tabCounts[$key] ?? 0) > 0)
            <span class="ml-1 px-2 rounded-full bg-primary/10 text-xs tabular-nums">{{ number_format($tabCounts[$key]) }}</span>
            @endif
        </a>
        @endif
    @endforeach
</nav>
