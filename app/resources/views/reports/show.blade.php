@php
    use App\Support\ReportChart;

    $rangeLabel = \Illuminate\Support\Carbon::parse($from)->format('j M Y')
        . ' – ' . \Illuminate\Support\Carbon::parse($to)->format('j M Y');
@endphp
<!DOCTYPE html>
<html lang="en" style="--report-accent: {{ $branding->accent }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{--
        A client's numbers are not public just because the URL is
        unauthenticated. The header set by the controller is what search
        engines actually obey; this tag covers the crawlers that only read
        markup.
    --}}
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>{{ $report->title ?? $space }} — {{ $rangeLabel }}</title>
    @vite('resources/css/report.css')
</head>
<body>
<main class="report">
    <header class="report-header">
        <div>
            {{--
                The mark and the name together, not one or the other. A square
                mark on its own does not say who prepared the report, which is
                the whole job of this line.
            --}}
            <div class="report-brand">
                @if ($branding->logoUrl())
                    <img src="{{ $branding->logoUrl() }}" alt="" class="report-logo"
                         onerror="this.remove()">
                @endif
                <p class="report-brand-name">{{ $branding->name }}</p>
            </div>
            <h1 class="report-title">{{ $report->title ?? $space.' — social performance' }}</h1>
        </div>
        <div class="report-meta">
            <strong>{{ $rangeLabel }}</strong>
            {{ $space }}<br>
            Times in {{ $timezone }}
        </div>
    </header>

    @forelse ($sections as $section)
        @php
            /** @var array<string, mixed> $payload */
            $payload = $section['report'];
            $labels = collect($payload['metrics'] ?? [])->pluck('label', 'key')->all();
            $chart = ReportChart::build($payload['series'] ?? ['metrics' => [], 'points' => []], $labels, $branding->accent);
            $kpis = array_merge(
                $payload['totals'] ?? [],
                array_filter([$payload['interactions'] ?? null]),
                $payload['rates'] ?? [],
            );
            $columns = $section['posts']['columns'] ?? [];
            $rows = $section['posts']['data'] ?? [];
        @endphp

        <section class="report-section">
            <div class="report-account">
                @if ($section['account']->avatar)
                    {{--
                        A dead avatar URL — a deleted S3 object, a platform CDN
                        that expired the link — must not leave a broken-image
                        icon on the one page a client sees.
                    --}}
                    <img src="{{ $section['account']->avatar }}" alt="" class="report-avatar"
                         onerror="this.remove()">
                @endif
                <div>
                    <p class="report-account-name">{{ $section['account']->display_name }}</p>
                    <p class="report-account-handle">{{ $section['account']->social }}</p>
                </div>
            </div>

            @if ($kpis === [])
                <p class="report-empty">No metrics have been collected for this account yet.</p>
            @else
                <div class="report-kpis">
                    @foreach ($kpis as $kpi)
                        @php
                            $value = $kpi['value'] ?? null;
                            /*
                             * A rate is identified by the denominator it names,
                             * not by a unit: totals carry `unit` (people,
                             * events) and rates carry none, so keying on
                             * `unit === 'percent'` printed a 6.47% engagement
                             * rate as a bare "6". Rates also move in percentage
                             * POINTS and report it under `change_pp`, because
                             * calling 2% to 3% a 50% rise is true and useless.
                             */
                            $isRate = array_key_exists('denominator_key', $kpi);
                            $change = $isRate ? ($kpi['change_pp'] ?? null) : ($kpi['change_pct'] ?? null);
                        @endphp
                        <div class="report-kpi">
                            <p class="report-kpi-label">{{ $kpi['label'] }}</p>
                            {{--
                                A metric the platform will not stand behind
                                prints an em dash and says why, exactly as the
                                app and the CSV export do. This page leaves the
                                product and gets quoted back, so a stale figure
                                dressed as current would be the most damaging
                                place in the whole product to show one.
                            --}}
                            <p class="report-kpi-value {{ $value === null ? 'is-unavailable' : '' }}">
                                @if ($value === null)
                                    &mdash;
                                @elseif ($isRate)
                                    {{ number_format((float) $value, 2) }}%
                                @else
                                    {{ number_format((float) $value) }}
                                @endif
                            </p>
                            @if ($value === null && ($kpi['reason'] ?? null))
                                <p class="report-kpi-note">Not available: {{ str_replace('_', ' ', $kpi['reason']) }}</p>
                            @elseif ($change !== null)
                                <p class="report-kpi-change {{ $change > 0 ? 'is-up' : ($change < 0 ? 'is-down' : 'is-flat') }}">
                                    {{ $change > 0 ? '+' : '' }}{{ number_format((float) $change, 1) }}{{ $isRate ? ' pts' : '%' }}
                                    vs previous {{ $payload['range']['days'] ?? '' }} days
                                </p>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif

            @unless ($chart['empty'])
                <div class="report-chart">
                    <div class="report-chart-legend">
                        @foreach ($chart['lines'] as $line)
                            <span class="report-chart-key">
                                <span class="report-swatch" style="background: {{ $line['color'] }}"></span>
                                {{ $line['label'] }} ({{ number_format($line['total']) }})
                            </span>
                        @endforeach
                    </div>
                    <svg viewBox="0 0 {{ $chart['width'] }} {{ $chart['height'] }}" role="img"
                         aria-label="Daily performance over the reporting period">
                        <line x1="0" y1="{{ $chart['height'] }}" x2="{{ $chart['width'] }}"
                              y2="{{ $chart['height'] }}" stroke="#e4e4e7" stroke-width="1"/>
                        @foreach ($chart['lines'] as $line)
                            @foreach ($line['segments'] as $segment)
                                <path d="{{ $segment }}" fill="none" stroke="{{ $line['color'] }}"
                                      stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            @endforeach
                        @endforeach
                    </svg>
                    <div class="report-axis">
                        <span>{{ $chart['first_date'] }}</span>
                        <span>Peak {{ number_format($chart['max']) }}</span>
                        <span>{{ $chart['last_date'] }}</span>
                    </div>
                    @if ($chart['omitted'] !== [])
                        <p class="report-note">Not plotted, to keep the chart readable:
                            {{ implode(', ', $chart['omitted']) }}.</p>
                    @endif
                    @if ($payload['series']['note'] ?? null)
                        <p class="report-note">{{ $payload['series']['note'] }}</p>
                    @endif
                </div>
            @endunless

            @if ($rows !== [])
                <div class="report-table-wrap">
                    <table class="report-table">
                        <thead>
                        <tr>
                            <th>Post</th>
                            @foreach ($columns as $column)
                                <th>{{ $column['label'] }}</th>
                            @endforeach
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($rows as $row)
                            <tr>
                                <td>
                                    <span class="report-post-excerpt">
                                        @if ($row['permalink'])
                                            <a href="{{ $row['permalink'] }}" target="_blank"
                                               rel="noopener nofollow">{{ $row['excerpt'] ?: 'View post' }}</a>
                                        @else
                                            {{ $row['excerpt'] ?: '—' }}
                                        @endif
                                    </span>
                                    <span class="report-post-date">
                                        {{ $row['published_at'] ? \Illuminate\Support\Carbon::parse($row['published_at'])->setTimezone($timezone)->format('j M Y, H:i') : '' }}
                                    </span>
                                </td>
                                @foreach ($columns as $column)
                                    @php $cell = $row['metrics'][$column['key']]['value'] ?? null; @endphp
                                    <td class="{{ $cell === null ? 'is-blank' : '' }}">
                                        {{ $cell === null ? '—' : number_format((float) $cell) }}
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            @php $coverage = $payload['coverage'] ?? null; @endphp
            @if ($coverage)
                <p class="report-note">
                    {{ $coverage['posts_in_range'] }} posts published on
                    {{ $coverage['days_with_posts'] }} of {{ $coverage['days_in_range'] }} days.
                    @if (($coverage['posts_imported'] ?? 0) > 0)
                        {{ $coverage['posts_imported'] }} were imported history rather than published here.
                    @endif
                </p>
            @endif

            @if (($payload['collection']['reason'] ?? null) && ($payload['collection']['state'] ?? null) !== 'healthy')
                <p class="report-callout">
                    Some figures could not be collected for this account
                    ({{ str_replace('_', ' ', $payload['collection']['reason']) }}). Blank cells
                    mean “not reported”, never zero.
                </p>
            @endif
        </section>
    @empty
        <section class="report-section">
            <p class="report-empty">This report has no accounts to show.</p>
        </section>
    @endforelse

    <footer class="report-footer">
        <div>
            @if ($branding->footer)
                {{ $branding->footer }}
            @else
                Prepared by {{ $branding->name }}.
            @endif
            @unless ($branding->hideZilfu)
                Powered by <a href="{{ config('app.url') }}" rel="noopener">{{ config('app.name') }}</a>.
            @endunless
        </div>
        <button type="button" class="report-print" onclick="window.print()">Save as PDF</button>
    </footer>
</main>
</body>
</html>
