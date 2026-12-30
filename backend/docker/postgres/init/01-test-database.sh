#!/bin/sh
# Runs once, when the development data volume is created.
set -e
createdb --username "$POSTGRES_USER" --owner "$POSTGRES_USER" nexora_test
