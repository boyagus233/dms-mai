@php
$height = $height ?? 28;
@endphp
<span class="d-inline-flex align-items-center"><img src="{{ asset('assets/img/favicon/favicon-32x32.png') }}" alt="{{ config('variables.appName') }}" style="height: {{ (int) $height }}px; width: auto;" /></span>
