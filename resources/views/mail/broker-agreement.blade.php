<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Countersign a referral agreement</title></head>
<body style="margin:0;padding:0;background:#F3F5F9;font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0F1B33">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F3F5F9;padding:28px 12px"><tr><td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px">
<tr><td style="background:#0F2747;border-radius:12px 12px 0 0;padding:22px 28px">
  <div style="color:#9FB0CC;font-size:12px;letter-spacing:.08em;text-transform:uppercase">Team to Team Referrals</div>
  <div style="color:#fff;font-size:22px;font-weight:700;margin-top:8px">{{ $reminder ? 'Reminder: ' : '' }}Please countersign a referral agreement</div>
</td></tr>
<tr><td style="background:#fff;padding:26px 28px;font-size:15px;line-height:1.6">
  <p style="margin:0 0 14px">Dear {{ $name }},</p>
  <p style="margin:0 0 14px">{{ $receiving ? 'Your agent at '.$s['receiver'].' accepted a referral from '.$s['sender'].', and both agents signed the referral agreement.' : 'Your agent at '.$s['sender'].' referred a client to '.$s['receiver'].', and both agents and the receiving broker signed the referral agreement.' }} As their broker, please read it and countersign.</p>
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #E6EAF1;border-radius:10px;margin:6px 0 18px;font-size:14px">
    <tr><td style="padding:12px 16px;color:#5B6B86;width:40%">Client</td><td style="padding:12px 16px"><strong>{{ $s['client'] }}</strong></td></tr>
    <tr><td style="padding:0 16px 12px;color:#5B6B86">City</td><td style="padding:0 16px 12px">{{ $s['city'] }}</td></tr>
    <tr><td style="padding:0 16px 12px;color:#5B6B86">Referring team</td><td style="padding:0 16px 12px">{{ $s['sender'] }}</td></tr>
    <tr><td style="padding:0 16px 12px;color:#5B6B86">Receiving team</td><td style="padding:0 16px 12px">{{ $s['receiver'] }}</td></tr>
  </table>
  <p style="margin:0 0 22px" align="center"><a href="{{ $link }}" style="display:inline-block;background:#1A56C2;color:#fff;text-decoration:none;font-weight:600;font-size:15px;padding:12px 26px;border-radius:8px">Review and countersign</a></p>
  <p style="margin:0;color:#5B6B86;font-size:13px">{{ $receiving ? 'You can also reject it with a reason, or give your own referral form for this referral; both agents then sign it again.' : 'You can also reject it with a reason.' }} Team to Team Referrals provides the software only and receives no part of any fee.</p>
</td></tr>
<tr><td style="background:#fff;border-radius:0 0 12px 12px;padding:0 28px 22px"></td></tr>
<tr><td align="center" style="padding:16px 28px;font-size:12px;color:#8592A8;line-height:1.6">Team to Team Referrals · sent because you approved this agent’s team as their broker.</td></tr>
</table></td></tr></table>
</body></html>
