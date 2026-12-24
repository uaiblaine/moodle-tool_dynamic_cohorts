# HV: a condition whose description throws stops its rule from being deleted.
s{            \} catch \(\\Throwable \$exception\) \{
                \$name \= \$condition\-\>get\(\'classname\'\)\;}{            \} catch (\\Exception \$exception) \{
                \$name = \$condition->get('classname');}s;
