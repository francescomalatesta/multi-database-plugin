@foreach ($databases as $database)
if ! sudo {{ $client }} -e "REVOKE ALL PRIVILEGES ON \`{{ $database }}\`.* FROM '{{ $username }}'@'{{ $host }}'"; then
    echo "No privileges of {{ $username }} on {{ $database }} to revoke"
fi
@endforeach

if ! sudo {{ $client }} -e "FLUSH PRIVILEGES"; then
    echo 'VITO_SSH_ERROR' && exit 1
fi

echo "User {{ $username }} unlinked from {{ implode(', ', $databases) }}"
