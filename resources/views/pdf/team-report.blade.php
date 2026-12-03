@php
    $pct = fn ($v) => $v === null ? '—' : $v.'%';
    $range = $period->from->toFormattedDateString().' – '.$period->to->toFormattedDateString();
@endphp
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>{{ $group->name }}: team performance</title>
<style>
  @page { margin: 26px 30px 40px; }
  body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #0E1B3D; margin: 0; }
  .band { background: #0E1B3D; color: #fff; padding: 18px 22px; border-radius: 10px; }
  .band table { width: 100%; border-collapse: collapse; }
  .band td { vertical-align: middle; padding: 0; }
  .kicker { color: #FF9A4D; font-size: 9px; letter-spacing: 1.5px; text-transform: uppercase; font-weight: bold; }
  .title { font-size: 21px; font-weight: bold; margin: 3px 0 2px; }
  .sub { color: #C9D2EA; font-size: 10.5px; }
  .accent { height: 4px; background: #2451F5; border-radius: 2px; margin: 10px 0 14px; }
  .tiles { width: 100%; border-collapse: separate; border-spacing: 8px 0; margin: 0 -8px; }
  .tile { background: #F3F6FD; border: 1px solid #E2E8F6; border-radius: 8px; padding: 10px 12px; width: 16.6%; }
  .tile .n { font-size: 19px; font-weight: bold; color: #0E1B3D; }
  .tile .l { font-size: 8.5px; color: #5B6785; text-transform: uppercase; letter-spacing: .6px; }
  .tile .s { font-size: 8.5px; color: #5B6785; margin-top: 2px; }
  h2 { font-size: 12.5px; margin: 18px 0 6px; }
  .muted { color: #5B6785; }
  .grid { width: 100%; border-collapse: collapse; }
  .grid th { background: #0E1B3D; color: #fff; font-size: 8.5px; text-transform: uppercase; letter-spacing: .5px; padding: 7px 6px; text-align: right; }
  .grid th.l, .grid td.l { text-align: left; }
  .grid td { padding: 6px; border-bottom: 1px solid #E6EAF4; text-align: right; }
  .grid tr.z td { background: #F8FAFE; }
  .grid .grp { background: #2451F5; }
  .rate { font-weight: bold; }
  .pill { font-size: 8px; padding: 1px 6px; border-radius: 8px; }
  .on { background: #E3F6EC; color: #11734B; } .off { background: #FDECEC; color: #B42318; }
  .top td { padding: 5px 6px; border-bottom: 1px solid #E6EAF4; }
  .top td.rank { width: 18px; padding: 4px 0; text-align: center; background: #FF7A1A; color: #fff; font-weight: bold; font-size: 9px; border-bottom: 2px solid #fff; }
  .foot { position: fixed; bottom: -26px; left: 0; right: 0; font-size: 8px; color: #8A94AE; }
  .foot .r { float: right; }
  .note { margin-top: 12px; font-size: 8.5px; color: #5B6785; }
</style></head><body>
<div class="foot">Team to Team Referrals · {{ $group->name }} · Generated {{ now()->toDayDateTimeString() }} UTC · Confidential: for this network’s owners and members<span class="r"></span></div>

<div class="band"><table><tr>
  <td>
    <div class="kicker">{{ $team ? 'Your team’s performance' : 'Team performance report' }}</div>
    <div class="title">{{ $team ?? $group->name }}</div>
    <div class="sub">{{ $team ? $group->name.' · ' : '' }}{{ $range }}@if ($applied) · {{ implode(' · ', $applied) }}@endif</div>
  </td>
  @if ($logo)
  <td style="text-align:right; width:170px"><span style="background:#fff; padding:7px 10px; border-radius:8px; display:inline-block"><img src="data:image/png;base64,{{ $logo }}" style="height:30px" alt="Team to Team Referrals"></span></td>
  @endif
</tr></table></div>
<div class="accent"></div>

@if ($place)
<table class="tiles"><tr>
  <td class="tile"><div class="l">Rank in network</div><div class="n">{{ $place['rank'] ? '#'.$place['rank'] : '—' }}</div><div class="s">of {{ $place['of'] }} teams{{ $restricted ? ' · by service quality' : '' }}</div></td>
  <td class="tile"><div class="l">Referrals sent</div><div class="n">{{ $place['row']['sent'] }}</div><div class="s">{{ $place['row']['sentClosed'] }} closed · {{ $place['row']['sentOpen'] }} open</div></td>
  <td class="tile"><div class="l">Sent closure rate</div><div class="n">{{ $pct($place['row']['sentRate']) }}</div><div class="s">of finished referrals</div></td>
  <td class="tile"><div class="l">Referrals received</div><div class="n">{{ $place['row']['received'] }}</div><div class="s">{{ $place['row']['receivedClosed'] }} closed · {{ $place['row']['receivedOpen'] }} open</div></td>
  <td class="tile"><div class="l">Received closure rate</div><div class="n">{{ $pct($place['row']['receivedRate']) }}</div><div class="s">of finished referrals</div></td>
  <td class="tile"><div class="l">Cities</div><div class="n">{{ $place['row']['cities'] }}</div><div class="s">{{ $place['row']['active'] ? 'Active' : 'Inactive' }}</div></td>
</tr></table>
@else
<table class="tiles"><tr>
  <td class="tile"><div class="l">Teams</div><div class="n">{{ $summary['teams'] }}</div><div class="s">{{ $summary['active'] }} active</div></td>
  <td class="tile"><div class="l">Referrals sent</div><div class="n">{{ $summary['sent'] }}</div><div class="s">{{ $summary['sentClosed'] }} closed</div></td>
  <td class="tile"><div class="l">Sent closure rate</div><div class="n">{{ $pct($summary['sentRate']) }}</div><div class="s">of finished referrals</div></td>
  <td class="tile"><div class="l">Referrals received</div><div class="n">{{ $summary['received'] }}</div><div class="s">{{ $summary['receivedClosed'] }} closed</div></td>
  <td class="tile"><div class="l">Received closure rate</div><div class="n">{{ $pct($summary['receivedRate']) }}</div><div class="s">of finished referrals</div></td>
  <td class="tile"><div class="l">Sent none</div><div class="n">{{ $summary['noSent'] }}</div><div class="s">teams in this period</div></td>
</tr></table>
@endif

@if ($top)
<h2>Top teams <span class="muted" style="font-weight:normal; font-size:9.5px">{{ $restricted ? '· by service quality (this industry never ranks by referral counts)' : '· by referrals sent, then closed' }}</span></h2>
<table class="grid top" style="width:72%">
  @foreach ($top as $i => $t)
  <tr><td class="rank">{{ $i + 1 }}</td><td class="l" style="width:38%; padding-left:10px"><b>{{ $t['team'] }}</b></td>
    <td class="l">{{ $restricted ? 'Service score '.$t['score'] : $t['sent'].' sent · '.$t['sentClosed'].' closed · '.$t['receivedClosed'].' received & closed' }}</td></tr>
  @endforeach
</table>
@endif

<h2>{{ $place ? 'Details' : 'All teams' }} <span class="muted" style="font-weight:normal; font-size:9.5px">· {{ count($rows) }} {{ count($rows) === 1 ? 'team' : 'teams' }}</span></h2>
<table class="grid">
  <thead>
    <tr><th class="l" rowspan="2" style="vertical-align:bottom">Team</th><th rowspan="2" style="vertical-align:bottom">Cities</th><th rowspan="2" class="l" style="vertical-align:bottom">Status</th>
      <th colspan="4" class="grp" style="text-align:center">Referrals sent</th><th colspan="4" class="grp" style="text-align:center; background:#FF7A1A">Referrals received</th></tr>
    <tr><th>Sent</th><th>Closed</th><th>Open</th><th>Closure</th><th>Received</th><th>Closed</th><th>Open</th><th>Closure</th></tr>
  </thead>
  <tbody>
  @forelse ($rows as $i => $r)
    <tr class="{{ $i % 2 ? 'z' : '' }}">
      <td class="l"><b>{{ $r['team'] }}</b>@if ($r['places'])<br><span class="muted" style="font-size:8px">{{ \Illuminate\Support\Str::limit(implode(', ', $r['places']), 70) }}</span>@endif</td>
      <td>{{ $r['cities'] }}</td>
      <td class="l"><span class="pill {{ $r['active'] ? 'on' : 'off' }}">{{ $r['active'] ? 'Active' : 'Inactive' }}</span></td>
      <td>{{ $r['sent'] }}</td><td>{{ $r['sentClosed'] }}</td><td>{{ $r['sentOpen'] }}</td><td class="rate">{{ $pct($r['sentRate']) }}</td>
      <td>{{ $r['received'] }}</td><td>{{ $r['receivedClosed'] }}</td><td>{{ $r['receivedOpen'] }}</td><td class="rate">{{ $pct($r['receivedRate']) }}</td>
    </tr>
  @empty
    <tr><td colspan="11" class="l muted" style="padding:14px 6px">No teams match these filters.</td></tr>
  @endforelse
  </tbody>
</table>

<p class="note">How this is counted: referrals are counted by the day they were sent. Referrals marked “not a real client” and referrals the sender withdrew are left out. “Sent” never includes leads from the public website; “Received” does. Closure rate = closed ÷ finished (closed, lost, declined or expired), so referrals still being worked don’t lower it. Client details and referral fees are never included in this report.</p>
</body></html>
