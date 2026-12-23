<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Claim {{ $d['city'] }}</title></head>
<body style="margin:0;padding:0;background:#F3F5F9;font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0F1B33">
<div style="display:none;max-height:0;overflow:hidden">@if ($re){{ $d['inviter'] }} invited you to be the {{ $d['city'] }} agent in {{ $d['network'] }}: buyer and seller referrals from agents across the US. Free to join.@else{{ $d['inviter'] }} saved {{ $d['city'] }} for you in {{ $d['network'] }}. Free to join.@endif</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F3F5F9;padding:28px 12px"><tr><td align="center">
<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:100%;max-width:600px">
<tr><td style="background:#0F2747;border-radius:12px 12px 0 0;padding:24px 28px">
  <div style="color:#9FB0CC;font-size:12px;letter-spacing:.08em;text-transform:uppercase">Team to Team Referrals</div>
  <div style="color:#fff;font-size:24px;font-weight:700;margin-top:8px;line-height:1.3">{{ $re ? 'Be the '.$d['city'].' agent' : 'You’re invited to claim '.$d['city'] }}</div>
  <div style="color:#C9D4E5;font-size:15px;margin-top:6px">{{ $d['network'] }}</div>
</td></tr>
<tr><td style="background:#fff;padding:28px 28px 8px;font-size:15px;line-height:1.6">
  <p style="margin:0 0 14px">{{ $d['first'] ? 'Hi '.$d['first'].',' : 'Hello,' }}</p>
  @if ($re)
  <p style="margin:0 0 14px"><strong>{{ $d['inviter'] }}</strong> has invited you to be the residential real estate agent team for <strong>{{ $d['city'] }}</strong> in <strong>{{ $d['network'] }}</strong>, a referral network of trusted agents across the United States.</p>
  <p style="margin:0 0 18px">Only one agent team holds each city. When a member agent elsewhere has a client buying or selling a home in {{ $d['city'] }}, that referral comes to you. When your own clients relocate, you refer them to a vetted member agent in their new city. Referral fees are paid brokerage to brokerage, under a standard broker-to-broker referral agreement.</p>
  @else
  <p style="margin:0 0 14px"><strong>{{ $d['inviter'] }}</strong> has invited you to represent <strong>{{ $d['city'] }}</strong> in <strong>{{ $d['network'] }}</strong>, a referral network of trusted {{ $d['industry'] }} on Team to Team Referrals.</p>
  <p style="margin:0 0 18px">Each city has one member team. When members in other cities have a client who needs help in {{ $d['city'] }}, they send that referral to you, and you send yours to them. Every referral is tracked from introduction to closing.</p>
  @endif
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #E6EAF1;border-radius:10px;margin:0 0 20px;font-size:14px">
    <tr><td style="padding:14px 16px 6px;color:#5B6B86;width:38%">{{ $re ? 'Your market' : 'Your city' }}</td><td style="padding:14px 16px 6px"><strong>{{ $d['city'] }}</strong></td></tr>
    <tr><td style="padding:6px 16px;color:#5B6B86">Network</td><td style="padding:6px 16px">{{ $d['network'] }}</td></tr>
    <tr><td style="padding:6px 16px;color:#5B6B86">Invited by</td><td style="padding:6px 16px">{{ $d['inviter'] }}</td></tr>
    <tr><td style="padding:6px 16px 14px;color:#5B6B86">Cost</td><td style="padding:6px 16px 14px">@if ($d['feeOn'])Free to join, no card needed. ${{ number_format($d['fee']) }} a month per city starts only after your first closed referral{{ $d['freeDays'] > 0 ? ', and never in your first '.$d['freeDays'].' days' : '' }}.@else Free to join, no card needed.@endif</td></tr>
  </table>
  <p style="margin:0 0 8px" align="center"><a href="{{ $d['url'] }}" style="display:inline-block;background:#1A56C2;color:#fff;text-decoration:none;font-weight:600;font-size:16px;padding:14px 30px;border-radius:8px">{{ $re ? 'Accept and claim '.$d['city'] : 'Claim '.$d['city'] }}</a></p>
  <p style="margin:0 0 22px;color:#5B6B86;font-size:13px" align="center">Takes about five minutes. You’ll create your account, then the city is yours.</p>
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F6F8FC;border-radius:10px;margin:0 0 20px;font-size:14px">
    <tr><td style="padding:16px 18px 4px;font-weight:600">What you get</td></tr>
    @if ($re)
    <tr><td style="padding:4px 18px">✓&nbsp; Buyer and seller referrals for {{ $d['city'] }} from member agents across the US</td></tr>
    <tr><td style="padding:4px 18px">✓&nbsp; A trusted agent to receive your relocating clients in every member city</td></tr>
    <tr><td style="padding:4px 18px">✓&nbsp; Referral fees paid brokerage to brokerage, under the standard agreement or your brokerage’s own form</td></tr>
    <tr><td style="padding:4px 18px">✓&nbsp; Your agent profile in the member directory, with your license and reviews</td></tr>
    <tr><td style="padding:4px 18px 16px">✓&nbsp; Every referral tracked from first call to closing, in one place</td></tr>
    @else
    <tr><td style="padding:4px 18px">✓&nbsp; Referrals from member teams in other cities, sent straight to you</td></tr>
    <tr><td style="padding:4px 18px">✓&nbsp; A professional profile in the member directory</td></tr>
    <tr><td style="padding:4px 18px 16px">✓&nbsp; Tracked referrals, agreements and fees in one place, from introduction to closing</td></tr>
    @endif
  </table>
  @if ($re)<p style="margin:0 0 14px;font-size:14px"><strong>Have ready:</strong> your real estate license number and state, and your managing broker’s name and email (your broker approves your team once, by email).</p>@endif
  <p style="margin:0 0 22px;color:#5B6B86;font-size:13px">This invitation is for you only and is valid until {{ $d['expires'] }}. If the button doesn’t work, copy this link into your browser:<br><a href="{{ $d['url'] }}" style="color:#1A56C2;word-break:break-all">{{ $d['url'] }}</a></p>
</td></tr>
<tr><td style="background:#fff;border-radius:0 0 12px 12px;padding:0 28px 24px;font-size:14px;line-height:1.6">
  <p style="margin:0;border-top:1px solid #E6EAF1;padding-top:16px">Kind regards,<br><strong>{{ $d['inviter'] }}</strong><br><span style="color:#5B6B86">{{ $d['network'] }} · Team to Team Referrals</span></p>
</td></tr>
<tr><td align="center" style="padding:16px 28px;font-size:12px;color:#8592A8;line-height:1.6">You received this because {{ $d['inviter'] }} invited you to {{ $d['network'] }}. Not interested? Simply ignore this email.<br>Questions? {{ $d['support'] }} · {{ $d['company'] }}</td></tr>
</table></td></tr></table>
</body></html>
