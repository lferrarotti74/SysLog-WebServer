#!/bin/sh
# One-shot job run by the "certs" service before the rest of the stack starts
set -eu
sh /generate.sh
# The official MySQL image runs these when it creates a new database
cp -p /opt/db-init/* /db-init/
