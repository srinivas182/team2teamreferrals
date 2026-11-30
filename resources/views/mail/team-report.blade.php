@php
    // Fixed status colours (TeamReport): background, text.
    $tones = ['waiting' => ['#FEF3C7', '#92400E'], 's1' => ['#E8F0FE', '#1A56C2'], 's2' => ['#EEE8FD', '#5B21B6'], 's3' => ['#DDF4F1', '#0F766E'],
        's4' => ['#E6E9FB', '#3730A3'], 'won' => ['#DCFCE7', '#15803D'], 'gone' => ['#EEF1F5', '#4B5563']];
    $tags = ['out' => ['#E8F0FE', '#1A56C2', 'OUT'], 'in' => ['#FFEDD5', '#C2410C', 'IN'], 'won' => ['#DCFCE7', '#15803D', 'WON'], 'lost' => ['#EEF1F5', '#4B5563', 'CLOSED']];
    $k = $report['kpis'];
    $th = 'padding:7px 0;border-bottom:1px solid #EEF1F6;color:#6B7A93;font-size:11px;text-transform:uppercase;letter-spacing:.05em;font-weight:600';
    $td = 'padding:10px 8px 10px 0;border-bottom:1px solid #F1F3F7;vertical-align:top;font-size:13px';
    $sub = 'color:#8592A8;font-size:12px';
    $pill = fn (string $tone) => 'display:inline-block;background:'.$tones[$tone][0].';color:'.$tones[$tone][1].';border-radius:999px;padding:3px 10px;font-size:12px;font-weight:600;white-space:nowrap';
@endphp
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Daily team report</title></head>
<body style="margin:0;padding:0;background:#F3F5F9;font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0F1B33">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F3F5F9;padding:28px 12px"><tr><td align="center">
<table role="presentation" width="640" cellpadding="0" cellspacing="0" style="width:100%;max-width:640px">

<tr><td style="background:#0F2747;border-radius:12px 12px 0 0;padding:22px 28px">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
    <td style="color:#9FB0CC;font-size:12px;letter-spacing:.08em;text-transform:uppercase">Team to Team Referrals</td>
    <td align="right" style="color:#9FB0CC;font-size:12px">{{ $date }}</td>
  </tr></table>
  <div style="color:#fff;font-size:24px;font-weight:700;margin-top:10px">Daily team report</div>
  <div style="color:#B9C6DB;font-size:14px;margin-top:4px">{{ $team }} · {{ $k['networks'] }} {{ $k['networks'] === 1 ? 'network' : 'networks' }}</div>
</td></tr>

<tr><td style="background:#fff;padding:22px 28px 6px">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
  @foreach ([['Referrals out', $k['out'], 'open', '#0F1B33', false], ['Referrals in', $k['in'], 'open', '#0F1B33', false], ['Closed won', $k['won'], 'last 30 days', '#15803D', false], ['Need attention', $k['attention'], $k['attention'] ? 'see below' : 'all on track', '#B45309', true]] as $i => [$label, $value, $hint, $colour, $warn])
    <td width="25%" style="padding:0 {{ $i < 3 ? '6' : '0' }}px 0 {{ $i > 0 ? '6' : '0' }}px"><div style="border:1px solid {{ $warn && $value ? '#F5D9A8' : '#E6EAF1' }};background:{{ $warn && $value ? '#FFFAF0' : '#fff' }};border-radius:10px;padding:14px">
      <div style="font-size:12px;color:{{ $warn && $value ? '#92400E' : '#5B6B86' }}">{{ $label }}</div>
      <div style="font-size:26px;font-weight:700;margin-top:4px;color:{{ $value || ! $warn ? $colour : '#0F1B33' }}">{{ $value }}</div>
      <div style="font-size:12px;color:{{ $warn && $value ? '#92400E' : '#5B6B86' }}">{{ $hint }}</div></div></td>
  @endforeach
  </tr></table>
</td></tr>

@if (count($report['attention']))
<tr><td style="background:#fff;padding:18px 28px 4px">
  <div style="font-size:12px;font-weight:700;color:#B45309;text-transform:uppercase;letter-spacing:.07em">Needs attention</div>
  @foreach (array_slice($report['attention'], 0, 8) as $a)
  <div style="border-left:3px solid #F59E0B;background:#FFFBF2;border-radius:4px;padding:10px 12px;font-size:14px;margin-top:8px">
    <strong>{{ $a['clientShort'] }}</strong> <span style="color:#5B6B86">· {{ $a['dir'] === 'out' ? 'Out' : 'In' }} · {{ $a['network'] }}</span>
    <div style="color:#92400E;font-size:13px;margin-top:2px">{{ $a['text'] }}</div>
  </div>
  @endforeach
</td></tr>
@endif

@foreach ($report['networks'] as $n)
<tr><td style="background:#fff;padding:24px 28px 0">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
    <td style="font-size:17px;font-weight:700">{{ $n['name'] }}</td>
    <td align="right" style="font-size:12px;color:#5B6B86;white-space:nowrap">Out <strong style="color:#0F1B33">{{ $n['out']['open'] }}</strong> &nbsp;·&nbsp; In <strong style="color:#0F1B33">{{ $n['in']['open'] }}</strong></td>
  </tr></table>
  <div style="height:1px;background:#E6EAF1;margin:10px 0 4px"></div>

  @foreach (['out' => ['↗ Out', '#1A56C2', 'Sent by', 'To'], 'in' => ['↙ In', '#C2410C', 'From', 'Given to']] as $dir => [$title, $colour, $col2, $col3])
    @php $rows = array_values(array_filter($n[$dir]['rows'], fn ($r) => in_array($r['kind'], ['waiting', 'open'], true))); @endphp
    @if (count($rows))
    <div style="font-size:12px;font-weight:700;color:{{ $colour }};letter-spacing:.07em;text-transform:uppercase;margin:14px 0 4px">{{ $title }}</div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
      <tr><td style="{{ $th }}">Client</td><td style="{{ $th }}">{{ $col2 }}</td><td style="{{ $th }}">{{ $col3 }}</td><td style="{{ $th }}">Status</td><td align="right" style="{{ $th }}">Days</td></tr>
      @foreach (array_slice($rows, 0, $limit) as $r)
      <tr>
        <td style="{{ $td }}"><strong>{{ $r['clientShort'] }}</strong><div style="{{ $sub }}">{{ $r['city'] }}</div></td>
        @if ($dir === 'out')
        <td style="{{ $td }}">{{ $r['ourShort'] ?? '—' }}</td>
        <td style="{{ $td }}">{{ $r['otherTeam'] ?? '—' }}@if ($r['otherShort'])<div style="{{ $sub }}">{{ $r['otherShort'] }}</div>@endif</td>
        @else
        <td style="{{ $td }}">{{ $r['otherTeam'] ?? '—' }}@if ($r['otherShort'])<div style="{{ $sub }}">{{ $r['otherShort'] }}</div>@endif</td>
        <td style="{{ $td }}">@if ($r['ourShort']){{ $r['ourShort'] }}@else<span style="color:#8592A8">Not accepted</span>@endif</td>
        @endif
        <td style="{{ $td }}"><span style="{{ $pill($r['tone']) }}">{{ $r['stage'] }}</span></td>
        <td align="right" style="{{ $td }};padding-right:0">{{ $r['days'] }}</td>
      </tr>
      @endforeach
    </table>
    @if (count($rows) > $limit)<div style="{{ $sub }};padding-top:6px">and {{ count($rows) - $limit }} more in the full report</div>@endif
    @endif
  @endforeach
  @if (! $n['out']['open'] && ! $n['in']['open'])<div style="{{ $sub }};padding:8px 0">Nothing open in this network.</div>@endif
</td></tr>
@endforeach

@if (count($report['changes']))
<tr><td style="background:#fff;padding:26px 28px 4px">
  <div style="font-size:12px;font-weight:700;color:#5B6B86;text-transform:uppercase;letter-spacing:.07em">Since yesterday</div>
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:6px">
  @foreach (array_slice($report['changes'], 0, 8) as $c)
    <tr>
      <td width="64" style="padding:7px 0;vertical-align:top"><span style="background:{{ $tags[$c['tag']][0] }};color:{{ $tags[$c['tag']][1] }};border-radius:4px;padding:2px 6px;font-size:10px;font-weight:700;letter-spacing:.04em">{{ $tags[$c['tag']][2] }}</span></td>
      <td style="padding:7px 0;font-size:13px"><strong>{{ $c['client'] }}</strong> {{ $c['what'] }}<div style="{{ $sub }}">{{ $c['where'] }}</div></td>
      <td align="right" style="padding:7px 0;{{ $sub }};white-space:nowrap;vertical-align:top">{{ $c['time'] }}</td>
    </tr>
  @endforeach
  </table>
  @if (count($report['changes']) > 8)<div style="{{ $sub }};padding-top:4px">and {{ count($report['changes']) - 8 }} more in the full report</div>@endif
</td></tr>
@endif

<tr><td style="background:#fff;border-radius:0 0 12px 12px;padding:26px 28px 30px" align="center">
  <a href="{{ $url }}" style="display:inline-block;background:#1A56C2;color:#fff;text-decoration:none;font-weight:600;font-size:15px;padding:12px 26px;border-radius:8px">Open full report</a>
</td></tr>
<tr><td align="center" style="padding:16px 28px;font-size:12px;color:#8592A8;line-height:1.6">
  Sent at 7am to team leaders and assistants. Client contact details are never included.<br><a href="{{ $settings }}" style="color:#8592A8">Email settings</a>
</td></tr>
</table></td></tr></table>
</body></html>
