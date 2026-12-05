#!/bin/sh
# Copies the two packages to their own repositories, which Packagist needs. Usage: integrations/publish.sh v0.3.1
set -e
cd "$(dirname "$0")/.."
for pair in laravel:einvoice-sk-laravel symfony-bundle:einvoice-sk-bundle; do
    commit=$(git subtree split --quiet --prefix="integrations/${pair%%:*}" HEAD)
    git push "https://github.com/adruvo/${pair##*:}.git" "$commit:refs/heads/main" "$commit:refs/tags/$1"
done
