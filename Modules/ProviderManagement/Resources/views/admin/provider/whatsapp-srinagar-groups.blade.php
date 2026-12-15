@extends('adminmodule::layouts.master')

@section('title', 'Srinagar WhatsApp groups')

@push('css_or_js')
    <style>
        .sg-head { display: flex; flex-wrap: wrap; justify-content: space-between; gap: .75rem 1rem; margin-bottom: 1rem; }
        .sg-head h4 { margin: 0 0 .25rem; font-size: 1.2rem; font-weight: 650; }
        .sg-head p { margin: 0; color: #667085; font-size: .875rem; max-width: 46rem; }
        .sg-stats { display: flex; flex-wrap: wrap; gap: .5rem; margin-bottom: 1rem; }
        .sg-stat { background: #fff; border: 1px solid #e4e7ec; border-radius: .65rem; padding: .55rem .8rem; min-width: 7rem; }
        .sg-stat b { display: block; font-size: 1.15rem; }
        .sg-stat span { color: #667085; font-size: .75rem; }
        .sg-stat.yes b { color: #166534; }
        .sg-stat.no b { color: #9a3412; }
        .sg-tools { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; margin-bottom: .75rem; }
        .sg-tools input, .sg-tools select, .sg-tools button {
            border: 1px solid #d0d5dd; border-radius: .5rem; background: #fff; padding: .45rem .7rem; font: inherit;
        }
        .sg-tools button { cursor: pointer; background: #0f766e; color: #fff; border-color: #0f766e; }
        .sg-table-wrap { background: #fff; border: 1px solid #e4e7ec; border-radius: .75rem; overflow: auto; }
        table.sg { width: 100%; border-collapse: collapse; font-size: .9rem; }
        table.sg th, table.sg td { text-align: left; padding: .6rem .75rem; border-top: 1px solid #eaecf0; vertical-align: top; }
        table.sg th { color: #667085; font-size: .72rem; letter-spacing: .04em; text-transform: uppercase; }
        table.sg tr.is-hidden { display: none; }
        .sg-miss { color: #9a3412; font-weight: 650; }
        .sg-tag { display: inline-block; margin-left: .35rem; font-size: .7rem; padding: .05rem .4rem; border-radius: 999px; background: #f8efdc; color: #8a5a12; }
    </style>
@endpush

@section('content')
    <div class="sg-head">
        <div>
            <h4>Srinagar WhatsApp groups</h4>
            <p>Members from the six trade groups, matched to provider profiles in this panel. Anyone logged into the admin panel can open this page.</p>
        </div>
        @include('providermanagement::admin.provider.partials._whatsapp-match-nav', ['active' => 'srinagar'])
    </div>

    <div class="sg-stats">
        <div class="sg-stat"><b>{{ $stats['members'] }}</b><span>WhatsApp members</span></div>
        <div class="sg-stat yes"><b>{{ $stats['registered'] }}</b><span>in the panel</span></div>
        <div class="sg-stat no"><b>{{ $stats['missing'] }}</b><span>not in the panel</span></div>
        @foreach($groups as $group)
            @php
                $groupRows = array_filter($rows, fn ($row) => $row['group_id'] === $group['id']);
                $groupRegistered = count(array_filter($groupRows, fn ($row) => $row['registered']));
            @endphp
            <div class="sg-stat"><b>{{ $groupRegistered }}/{{ count($groupRows) }}</b><span>{{ $group['title'] }}</span></div>
        @endforeach
    </div>

    <div class="sg-tools">
        <input id="sg-q" type="search" placeholder="Search name, phone, or provider">
        <select id="sg-filter">
            <option value="missing">Not in the panel</option>
            <option value="registered">In the panel</option>
            <option value="all">All members</option>
            @foreach($groups as $group)
                <option value="group:{{ $group['id'] }}">{{ $group['title'] }}</option>
            @endforeach
        </select>
        <button type="button" id="sg-copy">Copy visible rows</button>
    </div>

    <div class="sg-table-wrap">
        <table class="sg" id="sg-table">
            <thead>
                <tr>
                    <th>WhatsApp name</th>
                    <th>Phone</th>
                    <th>Group</th>
                    <th>Provider name</th>
                    <th>Provider profile</th>
                </tr>
            </thead>
            <tbody>
                @foreach($rows as $row)
                    @php
                        $providerNames = collect($row['providers'])->pluck('name')->implode(', ');
                        $search = strtolower($row['name'].' '.$row['phone'].' '.$row['group'].' '.$providerNames);
                    @endphp
                    <tr data-registered="{{ $row['registered'] ? 'yes' : 'no' }}" data-group="{{ $row['group_id'] }}" data-search="{{ $search }}">
                        <td>
                            {{ $row['name'] }}
                            @if($row['role'] === 'owner')<span class="sg-tag">owner</span>@endif
                            @if($row['role'] === 'you')<span class="sg-tag">you</span>@endif
                        </td>
                        <td>{{ $row['phone'] }}</td>
                        <td>{{ $row['group'] }}</td>
                        <td>
                            @if($row['providers'] === [])
                                <span class="sg-miss">Not in the panel</span>
                            @else
                                @foreach($row['providers'] as $provider)
                                    <div>{{ $provider['name'] }}</div>
                                @endforeach
                            @endif
                        </td>
                        <td>
                            @foreach($row['providers'] as $provider)
                                <div><a href="{{ $provider['url'] }}" target="_blank" rel="noopener">{{ $provider['name'] }}</a></div>
                            @endforeach
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection

@push('script')
    <script>
        (function () {
            const filter = document.getElementById('sg-filter');
            const query = document.getElementById('sg-q');
            const rows = Array.from(document.querySelectorAll('#sg-table tbody tr'));

            function apply() {
                const mode = filter.value;
                const q = query.value.trim().toLowerCase();
                rows.forEach((row) => {
                    const groupOk = mode.indexOf('group:') !== 0 || row.dataset.group === mode.slice(6);
                    const statusOk = mode === 'missing' ? row.dataset.registered === 'no'
                        : mode === 'registered' ? row.dataset.registered === 'yes'
                        : true;
                    const textOk = q === '' || (row.dataset.search || '').includes(q);
                    row.classList.toggle('is-hidden', !(groupOk && statusOk && textOk));
                });
            }

            document.getElementById('sg-copy').addEventListener('click', async () => {
                const lines = [['WhatsApp name', 'Phone', 'Group', 'Provider name', 'Provider profile']];
                rows.forEach((row) => {
                    if (row.classList.contains('is-hidden')) return;
                    const cells = row.querySelectorAll('td');
                    lines.push(Array.from(cells).map((cell) => cell.innerText.replace(/\s+/g, ' ').trim()));
                });
                const text = lines.map((line) => line.join('\t')).join('\n');
                try {
                    await navigator.clipboard.writeText(text);
                    document.getElementById('sg-copy').textContent = 'Copied';
                } catch (e) {
                    window.prompt('Copy this table', text);
                }
                setTimeout(() => { document.getElementById('sg-copy').textContent = 'Copy visible rows'; }, 1500);
            });

            filter.addEventListener('change', apply);
            query.addEventListener('input', apply);
            apply();
        })();
    </script>
@endpush
