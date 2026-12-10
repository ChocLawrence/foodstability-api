{!! $d['brand_name'] !!}
==========================================

@if(($d['kind'] ?? '') === 'post')
{!! $d['eyebrow'] !!}@if(!empty($d['meta'])) · {!! $d['meta'] !!}@endif


{!! $d['title'] !!}

@if(!empty($d['authors']))
{!! $d['authors'] !!}

@endif
@if(!empty($d['excerpt']))
{!! $d['excerpt'] !!}

@endif
@if(!empty($d['doi']))
DOI: {!! $d['doi'] !!}

@endif
{!! $d['cta_label'] !!}: {!! $d['cta_url'] !!}
@if(!empty($d['pdf_url']))
Full text (PDF): {!! $d['pdf_url'] !!}
@endif
@else
{!! $d['title'] !!}

{!! $d['body_text'] !!}
@endif


------------------------------------------
{!! $d['brand_name'] !!} — {!! $d['web_url'] !!}
You are receiving this email because you subscribed to the {!! $d['brand_name'] !!} newsletter.
Unsubscribe: {!! $d['unsubscribe_url'] !!}
