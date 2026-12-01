<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $team }} changed brokerage</title></head>
<body style="margin:0;padding:24px 12px;background:#F3F5F9;font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0F1B33">
<table role="presentation" width="600" align="center" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#fff;border-radius:12px">
<tr><td style="padding:26px 28px;font-size:15px;line-height:1.6">
  <div style="color:#8592A8;font-size:12px;letter-spacing:.08em;text-transform:uppercase;margin-bottom:10px">Team to Team Referrals</div>
  <p style="margin:0 0 14px">Dear {{ $broker }},</p>
  <p style="margin:0 0 14px">For your records: <strong>{{ $team }}</strong>, which you approved for {{ $oldBrokerage }}, has told us it is now with <strong>{{ $newBrokerage }}</strong>. New referrals for the team will be under the new brokerage once its broker approves.</p>
  <p style="margin:0;color:#5B6B86;font-size:13px">Referral agreements already signed under {{ $oldBrokerage }} are not changed. If this isn’t right, please contact the team’s leader.</p>
</td></tr></table>
</body></html>
