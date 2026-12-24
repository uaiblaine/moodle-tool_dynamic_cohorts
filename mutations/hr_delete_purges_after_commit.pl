# HR: a deletion clears the caches only before its commit.
s{            rule\:\:purge_caches\(\$ruleid\)\;
}{}s;
