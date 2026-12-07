# GF: the rules report reads every rule of the subtree for a viewer it will refuse.
s{if \(\$this->can_view\(\)\) \{\n(\s+\$managed = array_map)}{if (true) \{\n$1}s;
