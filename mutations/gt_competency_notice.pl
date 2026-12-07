# GT: with competencies disabled the competency form does not say why the search finds nothing.
s{if \(!get_config\('core_competency', 'enabled'\)\) \{\n(\s+\$mform->addElement\('static')}{if (false) \{\n$1}s;
