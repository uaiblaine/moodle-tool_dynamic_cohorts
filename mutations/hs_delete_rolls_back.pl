# HS: a deletion that fails half way keeps what it had deleted.
s{            \/\/ It throws the exception again \(\{\@see self\:\:save_form\(\)\}\)\.
            \$transaction\-\>rollback\(\$exception\)\;}{            \$transaction->allow_commit();
            throw \$exception;}s;
