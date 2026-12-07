# GJ: with competencies disabled the learning plan form does not say why it names no template.
s{if \(!get_config\('core_competency', 'enabled'\)\) \{\n(\s+\$mform->addElement\('static')}{if (false) \{\n$1}s;
