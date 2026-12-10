#!/usr/bin/env bash
#
# Alternating requests to the sandbox served in FrankenPHP worker mode with a
# single worker, so that every request goes through the same kernel (ADR 0004).
# Run with "make smoke-worker".

set -euo pipefail

base="http://localhost:${HTTP_PORT:-8080}"
rounds=3

fail() {
    echo "FAIL: $*" >&2
    exit 1
}

# Value of a JSON string member, enough for flat responses
member() {
    grep -o "\"$1\":\"[^\"]*\"" | head -n 1 | cut -d '"' -f 4
}

served() {
    curl --fail --silent --show-error "$base/health" | grep -o '"served":[0-9]*' | cut -d ':' -f 2
}

# The kernel stays in memory between requests
first=$(served)
second=$(served)
[ "$second" -gt "$first" ] || fail "not in worker mode: the health counter did not grow ($first, then $second)"

for round in $(seq "$rounds"); do
    # Each error gets its own correlation identifier
    a=$(curl --silent --show-error --header 'Content-Type: application/json' --data '{"message":""}' "$base/echo" | member instance)
    b=$(curl --silent --show-error --header 'Content-Type: application/json' --data '{"message":""}' "$base/echo" | member instance)
    [ -n "$a" ] && [ -n "$b" ] && [ "$a" != "$b" ] || fail "correlation identifiers shared between requests: '$a', '$b'"

    # A success after an error is unaffected
    curl --fail --silent --show-error --header 'Content-Type: application/json' --data '{"message":"worker"}' "$base/echo" \
        | grep --quiet '"message":"worker"' || fail "success after an error"

    # The negotiated format is not shared
    type=$(curl --fail --silent --show-error --output /dev/null --write-out '%{content_type}' --header 'Accept: application/xml' --header 'Content-Type: application/json' --data '{"message":"worker"}' "$base/echo")
    [[ "$type" == application/xml* ]] || fail "XML requested, $type given"
    type=$(curl --fail --silent --show-error --output /dev/null --write-out '%{content_type}' --header 'Content-Type: application/json' --data '{"message":"worker"}' "$base/echo")
    [[ "$type" == application/json* ]] || fail "JSON expected after an XML request, $type given"

    # Pagination and sorting do not keep the previous query
    curl --fail --silent --show-error "$base/numbers?page=2&itemsPerPage=3&sort=-value" \
        | grep --quiet '"items":\[92,91,90\].*"self":"/numbers?page=2&itemsPerPage=3&sort=-value"' || fail "sorted and paginated list"
    curl --fail --silent --show-error "$base/numbers" \
        | grep --quiet '"items":\[1,2,3,.*"self":"/numbers?page=1"' || fail "default list after a sorted one"
done

echo "Worker mode: no state leak over $rounds rounds, $(served) health requests served by the same process"
