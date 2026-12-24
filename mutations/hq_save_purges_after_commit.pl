# HQ: a save clears the caches only before its commit.
s{        rule\:\:purge_caches\(\(int\) \$rule\-\>get\(\'id\'\)\)\;
        return \$rule\;}{        return \$rule;}s;
