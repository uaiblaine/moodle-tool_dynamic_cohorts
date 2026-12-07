# EY: A broken interests condition still builds its SQL ("does not contain" then matches everyone).
s{if \(empty\(\$tags\) \|\| \$this->is_broken\(\)\) \{}{if (empty(\$tags)) \{}s;
