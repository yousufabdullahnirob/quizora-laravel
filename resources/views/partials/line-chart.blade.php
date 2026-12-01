{{-- Draws $data (label/value pairs, 0–100) into the canvas with id $id. --}}
@php($scale = $scale ?? ['min' => 0, 'max' => 100])
@push('vendor-scripts')
<script src="/vendor/chart/chart.umd.js"></script>
@endpush
@push('scripts')
<script type="application/json" id="{{ $id }}Data">@json($data)</script>
<script>
  (function () {
    var d = JSON.parse(document.getElementById('{{ $id }}Data').textContent);
    QZ.chart('{{ $id }}', {
      type: '{{ $type ?? 'line' }}',
      data: { labels: d.map(function (x) { return x.label; }), datasets: [{ label: '{{ $label ?? 'Score %' }}', data: d.map(function (x) { return x.value; }) }] },
      options: { scales: { y: @json($scale) } }
    });
  })();
</script>
@endpush
