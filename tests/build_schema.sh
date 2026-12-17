#!/bin/sh
# Binubuo muli ang install/schema.sql mula sa mga migration. Patakbuhin tuwing may bagong migration.
cd "$(dirname "$0")/.." || exit 1
HEAD=$(head -n 2 install/schema.sql)
{ printf "%s\n\n" "$HEAD"; cat install/migrations/*.sql; } > install/schema.sql.new && mv install/schema.sql.new install/schema.sql
echo "install/schema.sql: $(grep -c 'CREATE TABLE' install/schema.sql) table"
