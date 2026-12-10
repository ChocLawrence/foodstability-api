@php($web = config('newsletter.web_url'))
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>{{ $state === 'confirm' ? 'Unsubscribe' : 'Unsubscribed' }} · {{ config('newsletter.brand.name') }}</title>
  <style>
    *{box-sizing:border-box}
    body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:24px;background:#f7f6f1;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;color:#18231e}
    .card{width:100%;max-width:460px;background:#fff;border:1px solid #e2e8e3;border-radius:14px;overflow:hidden;box-shadow:0 10px 30px rgba(15,61,46,.08)}
    .bar{display:flex;align-items:center;gap:12px;padding:16px 24px;background:#134d39;color:#fff;font-weight:700}
    .bar img{width:36px;height:36px;border-radius:4px;background:#fff}
    .body{padding:28px 24px 30px}
    h1{margin:0 0 10px;font-size:22px;line-height:1.3}
    p{margin:0 0 18px;color:#5f6e66;line-height:1.6}
    .email{color:#18231e;font-weight:600}
    .actions{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
    .btn{display:inline-block;border:0;border-radius:9px;padding:11px 20px;font-size:15px;font-weight:600;cursor:pointer;text-decoration:none}
    .btn-danger{background:#c2412d;color:#fff}
    .btn-danger:hover{background:#a5361f}
    .btn-link{background:transparent;color:#17613f;padding-left:4px}
  </style>
</head>
<body>
  <div class="card">
    <div class="bar"><img src="{{ config('newsletter.brand.logo_url') }}" alt=""> {{ config('newsletter.brand.name') }}</div>
    <div class="body">
      @if($state === 'confirm')
        <h1>Unsubscribe from the newsletter?</h1>
        <p><span class="email">{{ $email }}</span> will no longer receive new-article alerts or announcements from the {{ config('newsletter.brand.name') }}.</p>
        <form method="POST" action="{{ url('unsubscribe/' . $token) }}" class="actions">
          <button type="submit" class="btn btn-danger">Unsubscribe</button>
          <a class="btn btn-link" href="{{ $web }}">Keep my subscription</a>
        </form>
      @elseif($state === 'done')
        <h1>You have been unsubscribed</h1>
        <p>You will not receive any more newsletter emails from us. You can subscribe again at any time on our website.</p>
        <div class="actions"><a class="btn btn-link" href="{{ $web }}">Go to the journal website</a></div>
      @else
        <h1>Already unsubscribed</h1>
        <p>This address is not on our mailing list (any more). No further action is needed.</p>
        <div class="actions"><a class="btn btn-link" href="{{ $web }}">Go to the journal website</a></div>
      @endif
    </div>
  </div>
</body>
</html>
