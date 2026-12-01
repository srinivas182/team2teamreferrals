<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Approve {{ $team['team'] }}</title></head>
<body style="margin:0;padding:0;background:#F3F5F9;font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0F1B33">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F3F5F9;padding:28px 12px"><tr><td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px">
<tr><td style="background:#0F2747;border-radius:12px 12px 0 0;padding:22px 28px">
  <div style="color:#9FB0CC;font-size:12px;letter-spacing:.08em;text-transform:uppercase">Team to Team Referrals</div>
  <div style="color:#fff;font-size:22px;font-weight:700;margin-top:8px">{{ $reminder ? 'Reminder: ' : '' }}Please approve your agents’ team</div>
</td></tr>
<tr><td style="background:#fff;padding:26px 28px;font-size:15px;line-height:1.6">
  <p style="margin:0 0 14px">Dear {{ $row['broker_name'] }},</p>
  <p style="margin:0 0 14px"><strong>{{ $team['team'] }}</strong>, led by {{ $team['leader'] }}, has named <strong>{{ $row['brokerage_name'] }}</strong> as its brokerage on Team to Team Referrals, a referral network for licensed agents run by {{ $network['name'] }} ({{ $network['state'] }}).</p>
  <p style="margin:0 0 14px">Before the team can send or receive referrals, we need you, as their broker, to approve it. Approving also signs the Network Broker Agreement once for your brokerage: referral fees are paid only brokerage to brokerage, and on each referral that closes the receiving brokerage pays the referring brokerage its referral fee (usually {{ $network['referral_fee'] }}%) and {{ $network['name'] }} a {{ $network['network_fee'] }}% network fee.</p>
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #E6EAF1;border-radius:10px;margin:6px 0 18px;font-size:14px">
    <tr><td style="padding:12px 16px;color:#5B6B86;width:40%">Team</td><td style="padding:12px 16px"><strong>{{ $team['team'] }}</strong> ({{ $team['members'] }} {{ $team['members'] === 1 ? 'person' : 'people' }})</td></tr>
    <tr><td style="padding:0 16px 12px;color:#5B6B86">Team leader</td><td style="padding:0 16px 12px">{{ $team['leader'] }} · {{ $team['leaderEmail'] }}</td></tr>
    @if (count($team['seats']))<tr><td style="padding:0 16px 12px;color:#5B6B86">Cities</td><td style="padding:0 16px 12px">{{ implode('; ', $team['seats']) }}</td></tr>@endif
    <tr><td style="padding:0 16px 12px;color:#5B6B86">Your licence, as given</td><td style="padding:0 16px 12px">{{ $row['broker_license'] }} ({{ $row['license_state'] }})</td></tr>
  </table>
  <p style="margin:0 0 22px" align="center"><a href="{{ $link }}" style="display:inline-block;background:#1A56C2;color:#fff;text-decoration:none;font-weight:600;font-size:15px;padding:12px 26px;border-radius:8px">Review and approve</a></p>
  <p style="margin:0;color:#5B6B86;font-size:13px">This link is valid until {{ \Carbon\CarbonImmutable::parse((string) $row['expires_at'])->toFormattedDateString() }}. If {{ $team['team'] }} isn’t part of your brokerage, open the link and choose “Decline”, or simply ignore this email.</p>
</td></tr>
<tr><td style="background:#fff;border-radius:0 0 12px 12px;padding:0 28px 22px"></td></tr>
<tr><td align="center" style="padding:16px 28px;font-size:12px;color:#8592A8;line-height:1.6">Team to Team Referrals · sent because {{ $team['leader'] }} named you as their broker.</td></tr>
</table></td></tr></table>
</body></html>
