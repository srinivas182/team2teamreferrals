<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Referral fee statement</title></head>
<body style="margin:0;padding:24px 12px;background:#F3F5F9;font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0F1B33">
<table role="presentation" width="600" align="center" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px;background:#fff;border-radius:12px">
<tr><td style="padding:26px 28px;font-size:15px;line-height:1.6">
  <div style="color:#8592A8;font-size:12px;letter-spacing:.08em;text-transform:uppercase;margin-bottom:10px">Team to Team Referrals</div>
  <p style="margin:0 0 14px">Dear {{ $name }},</p>
  <p style="margin:0 0 14px">The referral for <strong>{{ $client }}</strong> has closed. Under the signed referral agreement, <strong>{{ $payer }}</strong> pays <strong>{{ $payee }}</strong> a referral fee of <strong>{{ $amount }}</strong> by {{ $due }}. The statement is attached.</p>
  @if ($side === 'payer')
  <p style="margin:0 0 14px">Please pay it directly{{ $brokerage ? ', brokerage to brokerage,' : '' }} and mark it paid on your Earnings page.</p>
  @elseif ($side === 'payee')
  <p style="margin:0 0 14px">You’ll be told when it’s marked paid. Please confirm when you’ve received it.</p>
  @else
  <p style="margin:0 0 14px">You can mark it paid or received in your broker office.</p>
  @endif
  <p style="margin:20px 0 8px"><a href="{{ $link }}" style="display:inline-block;background:#1E4FD8;color:#fff;text-decoration:none;padding:11px 20px;border-radius:8px;font-weight:600">View referral fees</a></p>
  <p style="margin:12px 0 0;color:#5B6B86;font-size:13px">Team to Team Referrals never collects or holds referral fees and takes no share of them.</p>
</td></tr></table>
</body></html>
