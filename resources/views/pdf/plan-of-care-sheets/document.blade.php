@php
    $letterhead = config('notes.letterhead');
    $date = fn (?string $value): string => $value ? \Illuminate\Support\Carbon::parse($value)->format('m/d/Y') : '';
@endphp
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Plan of Care - {{ $sheet->patient_name }}</title>
    @include('pdf.notes.partials.styles')
    <style>
        @page { margin: 22px 30px; }
        body { font-size: 9.5px; }
        h2 { display: inline-block; margin: 6px 0 2px; padding: 1px 4px; background: #000; color: #fff; font-size: 10px; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; }
        .masthead { margin-bottom: 8px; }
        .payers { text-align: right; font-size: 11px; font-weight: bold; }
        .header td { width: 50%; padding: 2px 6px 2px 0; font-size: 10px; }
        .items td { width: 50%; padding: 2px 8px 2px 0; }
        .box { width: 7px; height: 7px; margin-right: 3px; }
        .fill { display: inline-block; min-width: 22px; padding: 0 2px; border-bottom: 1px solid #555; font-weight: bold; }
        .wide { min-width: 80px; }
        .filled { display: inline; padding: 0 5px; }
        .option { color: #444; }
        .circled { padding: 0 3px; border: 1px solid #000; border-radius: 6px; color: #000; font-weight: bold; }
        .sign-off { margin-top: 14px; font-size: 10px; }
        .sign-off td { width: 50%; }
    </style>
</head>
<body>
    <table class="masthead">
        <tr>
            <td>{{ $letterhead['practice'] }}: {{ $letterhead['phone'] }} &nbsp; {{ $letterhead['website'] }}</td>
            <td class="payers">
                @foreach (\App\Models\PlanOfCareSheet::payerTypes() as $payerType)
                    <span class="{{ $data['payer_type'] === $payerType ? 'circled' : '' }}">{{ $payerType }}</span>@unless ($loop->last) / @endunless
                @endforeach
            </td>
        </tr>
    </table>

    <table class="header">
        <tr>
            <td><strong>PX NAME:</strong> {{ $data['patient_name'] }}</td>
            <td><strong>DOB:</strong> {{ $date($data['dob']) }}</td>
        </tr>
        <tr>
            <td><strong>MD DX:</strong> {{ $data['md_diagnosis'] }}</td>
            <td><strong>PT DX:</strong> {{ $data['pt_diagnosis'] }}</td>
        </tr>
        <tr>
            <td colspan="2"><strong>PRECAUTION/S:</strong> {{ $data['precautions'] }}</td>
        </tr>
    </table>

    @foreach (\App\Models\PlanOfCareSheet::sections() as $section)
        <div><h2>{{ $section['title'] }}</h2></div>
        <table class="items">
            @php($column = 0)
            @foreach ($section['items'] as $key => $item)
                @php($values = $data['items'][$key])
                @php($wide = $item['wide'] ?? false)
                @if ($wide && $column === 1)
                    <td></td></tr>
                    @php($column = 0)
                @endif
                @if ($column === 0)
                    <tr>
                @endif
                <td @if ($wide) colspan="2" @endif>
                    <span class="box {{ $values['checked'] ? 'on' : '' }}"></span><strong>{{ $item['label'] }}:</strong>
                    @php($previousType = null)
                    @foreach (\App\Models\PlanOfCareSheet::parts($item['template']) as $part)
                        @if ($part['type'] === 'text')
                            {{ $part['text'] }}
                        @elseif ($part['type'] === 'blank')
                            <span class="fill {{ \App\Models\PlanOfCareSheet::isShortBlank($part['name']) ? '' : 'wide' }} {{ $values['checked'] && filled($values[$part['name']]) ? 'filled' : '' }}">{{ $values['checked'] ? $values[$part['name']] : '' }}&nbsp;</span>
                        @else
                            @if ($previousType === 'choice') | @endif
                            @foreach ($part['options'] as $option)
                                <span class="option {{ $values['checked'] && in_array($option, (array) $values[$part['name']], true) ? 'circled' : '' }}">{{ $option }}</span>@unless ($loop->last) | @endunless
                            @endforeach
                        @endif
                        @php($previousType = $part['type'])
                    @endforeach
                </td>
                @php($column = $wide ? 0 : 1 - $column)
                @if ($column === 0)
                    </tr>
                @elseif ($loop->last)
                    <td></td></tr>
                @endif
            @endforeach
        </table>
    @endforeach

    <div>
        @foreach (\App\Models\PlanOfCareSheet::fixedLines() as $line)
            <h2>{{ $line }}</h2>&nbsp;
        @endforeach
    </div>

    <table class="sign-off">
        <tr>
            <td>{{ $letterhead['supervising_therapist'] }}</td>
            <td><strong>IE Date:</strong> {{ $date($data['ie_date']) }}</td>
        </tr>
    </table>
</body>
</html>
