<div>
    <x-guardian::slot place="oauth-connections.top" /><x-guardian::slot place="oauth-connections.before" />guardian test
    page: oauth-connections
    @foreach ($connections as $connection) {{ $connection['provider'] }}:{{ $connection['linked'] ? 'linked' : 'not linked' }} @endforeach
    <x-guardian::slot place="oauth-connections.after" />
</div>
