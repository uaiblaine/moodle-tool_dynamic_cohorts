# GU: a stored checkbox "is not equal to", which the SQL reads and older rules carry, breaks the condition.
s{\$operators = \$field->datatype === self::FIELD_DATA_TYPE_CHECKBOX\n\s+\? \$this->get_menu_operators\(\)\n\s+: \$this->get_operators_for_datatype\(\$field->datatype\);}{\$operators = \$this->get_operators_for_datatype(\$field->datatype);}s;
