<div>guardian test page: oauth-connections @foreach ($connections as $connection){{ $connection['provider'] }}:{{ $connection['linked'] ? 'linked' : 'not linked' }} @endforeach</div>
