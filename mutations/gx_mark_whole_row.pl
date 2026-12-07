# GX: marking a rule broken or working saves every field of a copy read earlier.
s{if \(!\$this->get\('id'\)\) \{\n(\s+)\$this->save\(\);\n(\s+)return;}{if (true) \{\n$1\$this->save();\n$2return;}s;
