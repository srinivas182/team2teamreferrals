@php($agreed = $d['kind'] === 'agreed')
@php($money = fn ($c) => $c === null ? null : '$'.number_format($c / 100))
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $agreed ? 'Referral fee agreed' : 'New referral fee proposal' }}</title></head>
<body style="margin:0;padding:0;background:#F3F5F9;font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0F1B33">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F3F5F9;padding:28px 12px"><tr><td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px">
<tr><td style="background:#0F2747;border-radius:12px 12px 0 0;padding:22px 28px">
  <div style="color:#9FB0CC;font-size:12px;letter-spacing:.08em;text-transform:uppercase">Team to Team Referrals</div>
  <div style="color:#fff;font-size:22px;font-weight:700;margin-top:8px">{{ $agreed ? 'Referral fee agreed' : 'New referral fee proposal' }}</div>
  <div style="color:#C9D4E5;font-size:15px;margin-top:6px">{{ $d['client'] }} · {{ $d['city'] }}</div>
</td></tr>
<tr><td style="background:#fff;padding:26px 28px;font-size:15px;line-height:1.6">
  <p style="margin:0 0 14px">Hi {{ $d['toTeam'] }},</p>
  @if ($agreed)
  <p style="margin:0 0 18px"><strong>{{ $d['byName'] }}</strong> ({{ $d['byTeam'] }}) accepted a referral fee of <strong>{{ $d['to'] }}</strong> for {{ $d['client'] }}. The referral agreement now states this fee.</p>
  @else
  <p style="margin:0 0 18px"><strong>{{ $d['byName'] }}</strong> ({{ $d['byTeam'] }}) proposed a different referral fee for <strong>{{ $d['client'] }}</strong>.</p>
  @endif
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #E6EAF1;border-radius:10px;margin:0 0 18px"><tr>
    @if ($d['from'])
    <td style="padding:16px;text-align:center;color:#5B6B86">{{ $agreed ? 'Was' : 'Current' }}<br><span style="font-size:26px;font-weight:800;color:#8592A8;text-decoration:line-through">{{ $d['from'] }}</span></td>
    <td style="padding:16px;text-align:center;font-size:22px;color:#8592A8">→</td>
    @endif
    <td style="padding:16px;text-align:center;background:#FFF7E6;color:#92400E">{{ $agreed ? 'Agreed' : 'Proposed' }}<br><span style="font-size:32px;font-weight:800;color:#B45309">{{ $d['to'] }}</span></td>
  </tr></table>
  @if ($d['note'])<p style="margin:0 0 8px;color:#5B6B86;font-size:14px">Their note: “{{ $d['note'] }}”</p>@endif
  @if ($d['percent'] && $d['toAmount'] !== null)
  <p style="margin:0 0 20px;font-size:14px">On a $25,000 commission, that’s <strong>{{ $money($d['toAmount']) }}</strong>{{ $d['fromAmount'] !== null ? ' instead of '.$money($d['fromAmount']) : '' }}, paid brokerage to brokerage.</p>
  @endif
  <p style="margin:0 0 8px" align="center"><a href="{{ $d['url'] }}" style="display:inline-block;background:#1A56C2;color:#fff;text-decoration:none;font-weight:600;font-size:16px;padding:13px 26px;border-radius:8px">{{ $agreed ? 'Open the referral' : 'Review the proposal' }}</a></p>
  @if (! $agreed)
  <p style="margin:0;color:#5B6B86;font-size:13px" align="center">Accept, counter, or keep the current fee.{{ $d['hoursLeft'] !== null ? ' The referral needs an answer within '.$d['hoursLeft'].' hours.' : '' }}</p>
  @endif
</td></tr>
<tr><td align="center" style="padding:16px 28px;font-size:12px;color:#8592A8">You’re getting this because your team is on this referral. Manage emails in Settings → Notifications.</td></tr>
</table></td></tr></table>
</body></html>
