<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Help run {{ $d['network'] }}</title></head>
<body style="margin:0;padding:0;background:#F3F5F9;font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0F1B33">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F3F5F9;padding:28px 12px"><tr><td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px">
<tr><td style="background:#0F2747;border-radius:12px 12px 0 0;padding:24px 28px">
  <div style="color:#9FB0CC;font-size:12px;letter-spacing:.08em;text-transform:uppercase">Team to Team Referrals</div>
  <div style="color:#fff;font-size:24px;font-weight:700;margin-top:8px;line-height:1.3">Help run {{ $d['network'] }}</div>
  <div style="color:#C9D4E5;font-size:15px;margin-top:6px">{{ $roleName }}</div>
</td></tr>
<tr><td style="background:#fff;padding:28px;font-size:15px;line-height:1.6">
  <p style="margin:0 0 14px">{{ $d['first'] !== '' ? 'Hi '.$d['first'].',' : 'Hello,' }}</p>
  <p style="margin:0 0 14px"><strong>{{ $d['inviter'] }}</strong> has invited you to join the team that runs <strong>{{ $d['network'] }}</strong> on Team to Team Referrals, as <strong>{{ strtolower($roleName) }}</strong>.</p>
  @if ($d['role'] === 'co_owner')
  <p style="margin:0 0 18px">As a co-owner you can do everything the owner can: invite pros to open cities, decide applications, follow the network’s referrals, and manage its settings and members.</p>
  @else
  <p style="margin:0 0 18px">As a network assistant you’ll see every city and where it stands, invite pros to open cities, and decide applications.</p>
  @endif
  <p style="margin:0 0 8px" align="center"><a href="{{ $d['url'] }}" style="display:inline-block;background:#1A56C2;color:#fff;text-decoration:none;font-weight:600;font-size:16px;padding:14px 30px;border-radius:8px">Accept invitation</a></p>
  <p style="margin:0 0 22px;color:#5B6B86;font-size:13px" align="center">Sign in or create an account with this email address to accept.</p>
  <p style="margin:0;color:#5B6B86;font-size:13px">Valid until {{ $d['expires'] }}. If the button doesn’t work, copy this link into your browser:<br><a href="{{ $d['url'] }}" style="color:#1A56C2;word-break:break-all">{{ $d['url'] }}</a></p>
  <p style="margin:22px 0 0;border-top:1px solid #E6EAF1;padding-top:16px">Kind regards,<br><strong>{{ $d['inviter'] }}</strong><br><span style="color:#5B6B86">{{ $d['network'] }} · Team to Team Referrals</span></p>
</td></tr>
<tr><td align="center" style="padding:16px 28px;font-size:12px;color:#8592A8;line-height:1.6">You received this because {{ $d['inviter'] }} invited you. Not expecting it? Simply ignore this email.<br>{{ $d['company'] }}</td></tr>
</table></td></tr></table>
</body></html>
