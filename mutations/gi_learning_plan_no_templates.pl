# GI: with competencies disabled the learning plan form still names the templates.
s{if \(!get_config\('core_competency', 'enabled'\)\) \{\n(\s+)return \[\];}{if (false) \{\n$1return [];}s;
