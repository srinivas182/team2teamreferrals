@php
    $tone = ['waiting' => '#B45309', 'open' => '#1A62C2', 'won' => '#15803D', 'lost' => '#6B7280', 'not_taken' => '#6B7280'];
    $th = 'border-bottom:1px solid #e5e7eb;font-size:12px;color:#6b7280;text-align:left;padding:6px 8px';
    $td = 'border-bottom:1px solid #f3f4f6;padding:6px 8px;vertical-align:top';
@endphp
<!doctype html>
<html><body style="font-family:Arial,sans-serif;color:#1f2937;font-size:14px;max-width:760px">
<p>Good morning {{ $firstName }},</p>
<p>Here’s where {{ $team }}’s referrals stand today.</p>

<table cellpadding="0" cellspacing="0" style="margin:0 0 16px"><tr>
@foreach ([['Out', $report['out']['tiles']], ['In', $report['in']['tiles']]] as [$label, $t])
<td style="padding:10px 14px;border:1px solid #e5e7eb;border-radius:8px">
<div style="font-size:12px;color:#6b7280">Referrals {{ strtolower($label) }}</div>
<div style="font-size:22px;font-weight:bold">{{ $t['open'] }} open</div>
<div style="font-size:12px;color:#6b7280">{{ $t['waiting'] }} waiting to accept · {{ $t['working'] }} in progress · {{ $t['won'] }} won in the last 30 days</div>
</td><td style="width:12px"></td>
@endforeach
</tr></table>

@if (count($report['changes']))
<h3 style="margin:16px 0 6px">Since yesterday</h3>
<ul style="margin:0;padding-left:18px">
@foreach (array_slice($report['changes'], 0, 15) as $c)
<li>{{ $c['dir'] === 'out' ? 'Out' : 'In' }} · <strong>{{ $c['client'] }}</strong>: {{ $c['what'] }}</li>
@endforeach
</ul>
@endif

@foreach (['out' => 'Referrals out', 'in' => 'Referrals in'] as $dir => $title)
@php $rows = array_values(array_filter($report[$dir]['rows'], fn ($r) => in_array($r['kind'], ['waiting', 'open'], true))); @endphp
<h3 style="margin:20px 0 6px">{{ $title }} ({{ count($rows) }} open)</h3>
@if (count($rows))
<table cellpadding="0" cellspacing="0" style="border-collapse:collapse;width:100%">
<tr>
<th style="{{ $th }}">Client</th>
<th style="{{ $th }}">{{ $dir === 'out' ? 'Sent by' : 'From' }}</th>
<th style="{{ $th }}">{{ $dir === 'out' ? 'To' : 'Given to' }}</th>
<th style="{{ $th }}">Status</th>
<th style="{{ $th }}">For</th>
</tr>
@foreach (array_slice($rows, 0, $limit) as $r)
<tr>
<td style="{{ $td }}">{{ $r['clientShort'] }}<div style="font-size:12px;color:#6b7280">{{ $r['network'] }} · {{ $r['city'] }}</div></td>
@if ($dir === 'out')
<td style="{{ $td }}">{{ $r['ourPerson'] ?? '—' }}</td>
<td style="{{ $td }}">{{ $r['otherTeam'] ?? '—' }}@if ($r['otherPerson'])<div style="font-size:12px;color:#6b7280">{{ $r['otherPerson'] }}</div>@endif</td>
@else
<td style="{{ $td }}">{{ $r['otherTeam'] ?? '—' }}@if ($r['otherPerson'])<div style="font-size:12px;color:#6b7280">{{ $r['otherPerson'] }}</div>@endif</td>
<td style="{{ $td }}">{{ $r['ourPerson'] ?? 'Not accepted yet' }}</td>
@endif
<td style="{{ $td }}"><span style="color:{{ $tone[$r['kind']] }};font-weight:bold">{{ $r['stage'] }}</span>@foreach ($r['flags'] as $f)<div style="font-size:12px;color:#B45309">⚠ {{ $f }}</div>@endforeach</td>
<td style="{{ $td }}">{{ $r['days'] === 0 ? 'today' : $r['days'].' '.($r['days'] === 1 ? 'day' : 'days') }}</td>
</tr>
@endforeach
</table>
@if (count($rows) > $limit)<p style="color:#6b7280">And {{ count($rows) - $limit }} more on the report page.</p>@endif
@else
<p style="color:#6b7280">None open.</p>
@endif
@endforeach

<p style="margin:24px 0"><a href="{{ $url }}" style="background:#1A62C2;color:#fff;padding:10px 16px;border-radius:6px;text-decoration:none;font-weight:bold">Open the team report</a></p>
<p style="color:#9ca3af;font-size:12px">Team to Team Referrals · sent each morning to team leaders and assistants. Client contact details are never included. <a href="{{ $settings }}" style="color:#9ca3af">Stop these emails</a>.</p>
</body></html>
