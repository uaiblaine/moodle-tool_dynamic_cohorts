<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Plugin strings are defined here.
 *
 * @package     tool_dynamic_cohorts
 * @category    string
 * @copyright   2026 Anderson Blaine
 * @license     https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['add_rule'] = 'Adicionar nova regra';
$string['addcondition'] = 'Adicionar uma condição';
$string['addrule'] = 'Adicionar uma nova regra';
$string['after'] = 'Depois de';
$string['any'] = 'Qualquer';
$string['before'] = 'Antes de';
$string['broken'] = 'Quebrada';
$string['brokenoutofscope'] = 'Refere-se a algo que não está mais na categoria de cursos em que foi escrita. Remova ou reescreva esta condição.';
$string['brokenruleswarning'] = 'Existem regras quebradas que exigem sua atenção. <br /> Para corrigir uma regra quebrada, remova todas as condições quebradas. <br />Às vezes uma regra fica quebrada porque o SQL de correspondência de usuários falhou. Nesse caso todas as condições estão corretas, mas a regra é marcada como quebrada. Consulte os logs do Moodle procurando pelo evento "Falha na correspondência de usuários" e pelos erros de SQL relacionados. <br />Observe que, em qualquer caso, você precisa salvar a regra novamente para marcá-la como não quebrada.';
$string['bulkprocessing'] = 'Processamento em lote';
$string['bulkprocessing_help'] = 'Se esta opção estiver habilitada, os usuários serão adicionados e removidos do coorte em lote. Isso melhora significativamente o desempenho do processamento. No entanto, usar esta opção suprime o disparo de eventos quando usuários são adicionados ou removidos do coorte, a menos que a configuração do site \'Disparar eventos no processamento em lote\' esteja habilitada.';
$string['cachedef_conditionrecords'] = 'Condições de uma regra';
$string['cachedef_matchinguserscount'] = 'Quantidade de usuários correspondentes a uma regra';
$string['cachedef_rulesconditions'] = 'Regras com uma condição específica';
$string['cannotenablebrokenrule'] = 'Uma regra quebrada não pode ser habilitada';
$string['cannotenableemptyrule'] = 'Uma regra sem condições não pode ser habilitada. Adicione primeiro pelo menos uma condição.';
$string['categorynavigation'] = 'Regras de coortes dinâmicos';
$string['cf_include_missing_data'] = 'Incluir coortes sem dados preenchidos.';
$string['cf_include_missing_data_help'] = 'Alguns coortes podem ainda não ter valor definido para um campo personalizado. Esta opção inclui esses coortes no resultado final. Quando uma data é comparada, um coorte com a data desativada conta como sem dados preenchidos.';
$string['cf_includingmissingdatadesc'] = '(incluindo coortes sem dados preenchidos)';
$string['cohort'] = 'Coorte';
$string['cohortbusy'] = 'Outra regra está sendo salva neste momento. Aguarde um instante e salve novamente.';
$string['cohortid'] = 'Coorte';
$string['cohortid_help'] = 'O coorte a ser gerenciado por esta regra. Somente coortes que não são gerenciados por outros plugins aparecem nesta lista.';
$string['cohorts_max'] = 'Escolha no máximo {$a} coortes.';
$string['cohortswith'] = 'Coorte(s) com o campo';
$string['competencyids'] = 'Competências';
$string['competencyids_broken'] = 'Estas competências não existem mais (ids): {$a}. A regra parou e mantém os membros atuais. Remova-as desta condição, ou escolha outras, para retomá-la.';
$string['competencyids_max'] = 'Escolha no máximo {$a} competências.';
$string['competencyids_missing'] = 'Uma ou mais das competências escolhidas não existem mais.';
$string['competencylabel'] = '{$a->framework} › {$a->competency} ({$a->idnumber})';
$string['competencymatch'] = 'Correspondência';
$string['competencymatch_all'] = 'Todas elas';
$string['competencymatch_any'] = 'Pelo menos uma delas';
$string['competencymissing'] = 'Competência ausente (id {$a})';
$string['competencysearch'] = 'Buscar por competência, estrutura ou número de identificação';
$string['competencysource'] = 'Avaliação';
$string['competencysource_anycourse'] = 'Avaliação em qualquer curso';
$string['competencysource_anycourse_category_description'] = 'avaliada em qualquer curso da categoria "{$a}"';
$string['competencysource_anycourse_description'] = 'avaliada em qualquer curso';
$string['competencysource_course'] = 'Avaliação em um curso';
$string['competencysource_course_description'] = 'avaliada no curso "{$a}"';
$string['competencysource_global'] = 'Avaliação geral do site';
$string['competencysource_global_description'] = 'avaliação geral do site';
$string['competencysource_help'] = 'Qual avaliação é lida. A avaliação geral do site é a proficiência do usuário na competência, dada diretamente ou em um plano de aprendizagem, ou enviada por um curso cujas configurações de competências enviam as avaliações aos planos de aprendizagem (o padrão do núcleo). A avaliação em um curso é a dada nesse curso. "Qualquer curso" conta uma competência avaliada como proficiente em pelo menos um curso, que pode ser um curso diferente para cada competência.';
$string['competencysource_outofscope'] = 'Em uma categoria de cursos, a avaliação geral do site só é oferecida para competências das estruturas da própria categoria ou das suas subcategorias. Escolha uma avaliação dada em um curso.';
$string['competencystate'] = 'Proficiência';
$string['competencystate_help'] = 'Um usuário conta como não proficiente em uma competência quando não tem avaliação nela, tem uma avaliação sem proficiência ou uma avaliação não proficiente.';
$string['competencystate_notproficient'] = 'Não proficiente';
$string['competencystate_proficient'] = 'Proficiente';
$string['competencyunlabelled'] = 'Competência (id {$a})';
$string['completed:add'] = 'A regra foi adicionada';
$string['completed:delete'] = 'A regra foi excluída';
$string['completed:disable'] = 'A regra foi desabilitada';
$string['completed:enable'] = 'A regra foi habilitada';
$string['completed:update'] = 'A regra foi atualizada';
$string['completiondate'] = 'Data de conclusão';
$string['completionisdisabled'] = 'A conclusão está desabilitada no curso configurado';
$string['condition'] = 'Condição';
$string['condition:auth_method'] = 'Método de autenticação';
$string['condition:cohort_field'] = 'Campo do coorte';
$string['condition:cohort_field_description'] = 'Usuários que {$a->operator} coortes com o campo \'{$a->field}\' {$a->fieldoperator} {$a->fieldvalue}';
$string['condition:cohort_membership'] = 'Participação em coorte';
$string['condition:cohort_membership_broken_description'] = 'A condição está quebrada. Ela usa o mesmo coorte que a regra está configurada para gerenciar.';
$string['condition:cohort_membership_description'] = 'Usuários que {$a->operator} {$a->cohorts}';
$string['condition:competency_proficiency'] = 'Proficiência em competências';
$string['condition:competency_proficiency_all_notproficient'] = 'Usuários não proficientes em nenhuma destas competências ({$a->source}): {$a->competencies}';
$string['condition:competency_proficiency_all_proficient'] = 'Usuários proficientes em todas estas competências ({$a->source}): {$a->competencies}';
$string['condition:competency_proficiency_any_notproficient'] = 'Usuários não proficientes em pelo menos uma destas competências ({$a->source}): {$a->competencies}';
$string['condition:competency_proficiency_any_proficient'] = 'Usuários proficientes em pelo menos uma destas competências ({$a->source}): {$a->competencies}';
$string['condition:course_completed'] = 'Curso concluído';
$string['condition:course_completed_description'] = 'Usuários que concluíram o curso "{$a->course}" {$a->operator} {$a->timecompleted}';
$string['condition:course_not_completed'] = 'Curso não concluído';
$string['condition:course_not_completed_description'] = 'Usuários que não concluíram o curso "{$a->course}"';
$string['condition:learning_plan'] = 'Plano de aprendizagem';
$string['condition:learning_plan_description_has'] = 'Usuários com um plano de aprendizagem criado a partir de {$a->templates}{$a->unlinked}, com status: {$a->statuses}';
$string['condition:learning_plan_description_hasnot'] = 'Usuários sem um plano de aprendizagem criado a partir de {$a->templates}{$a->unlinked}, com status: {$a->statuses}';
$string['condition:profile_field_description'] = 'Usuários com {$a->field} {$a->fieldoperator} {$a->fieldvalue}';
$string['condition:user_created'] = 'Data de criação do usuário';
$string['condition:user_custom_profile'] = 'Campo de perfil personalizado do usuário';
$string['condition:user_enrolment'] = 'Inscrição do usuário';
$string['condition:user_enrolment_description'] = 'Usuários que estão {$a->operator} no curso "{$a->coursename}" (id {$a->courseid}) com o papel "{$a->role}" pelo método de inscrição "{$a->enrolmethod}"';
$string['condition:user_last_login'] = 'Último acesso do usuário';
$string['condition:user_profile'] = 'Campo padrão do perfil do usuário';
$string['condition:user_profile_interests'] = 'Interesses do usuário';
$string['condition:user_profile_interests_description'] = 'Usuários com interesses que contêm as seguintes tags {$a}';
$string['condition:user_profile_interests_description_not'] = 'Usuários com interesses que não contêm as seguintes tags {$a}';
$string['condition:user_role'] = 'Papel do usuário';
$string['condition:user_role_description_category'] = 'Usuários que {$a->operator} "{$a->role}" na categoria {$a->categoryname} (id {$a->categoryid})';
$string['condition:user_role_description_course'] = 'Usuários que {$a->operator} "{$a->role}" no curso {$a->coursename} (id {$a->courseid})';
$string['condition:user_role_description_system'] = 'Usuários que {$a->operator} "{$a->role}" no contexto do sistema';
$string['conditionchangesnotapplied'] = 'As alterações nas condições só são aplicadas quando você salvar o formulário da regra';
$string['conditionformtitle'] = 'Condição da regra';
$string['conditionnotincategory'] = 'A condição "{$a}" não está disponível em uma categoria de cursos.';
$string['conditionoutofscope'] = 'A condição "{$a}" se refere a algo fora desta categoria de cursos.';
$string['conditions'] = 'Condições';
$string['conditionsformtitle'] = 'Condições da regra';
$string['conditionstext'] = '{$a->conditions} ( lógica {$a->operator} )';
$string['delete_confirm'] = 'Tem certeza de que deseja excluir a regra?';
$string['delete_confirm_condition'] = 'Tem certeza de que deseja excluir esta condição?';
$string['delete_rule'] = 'Excluir regra';
$string['description'] = 'Descrição';
$string['description_help'] = 'Uma breve descrição desta regra';
$string['disable_confirm'] = 'Tem certeza de que deseja desabilitar a regra?';
$string['disabled'] = 'Desabilitada';
$string['donothaverole'] = 'não têm o papel';
$string['dynamic_cohorts:manage'] = 'Gerenciar regras';
$string['edit_rule'] = 'Editar regra';
$string['enable_confirm'] = 'Tem certeza de que deseja habilitar a regra?';
$string['enabled'] = 'Habilitada';
$string['enrolled'] = 'Inscritos';
$string['enrolmethod'] = 'Método de inscrição';
$string['event:conditioncreated'] = 'Condição criada';
$string['event:conditiondeleted'] = 'Condição excluída';
$string['event:conditionupdated'] = 'Condição atualizada';
$string['event:matchingfailed'] = 'Falha na correspondência de usuários';
$string['event:rulecreated'] = 'Regra criada';
$string['event:ruledeleted'] = 'Regra excluída';
$string['event:ruleupdated'] = 'Regra atualizada';
$string['ever'] = 'Alguma vez';
$string['everloggedin'] = 'Usuários que acessaram pelo menos uma vez';
$string['haverole'] = 'têm o papel';
$string['include_missing_data'] = 'Incluir usuários sem dados preenchidos.';
$string['include_missing_data_help'] = 'Alguns usuários podem ainda não ter valor definido para um campo personalizado. Esta opção inclui esses usuários no resultado final. Quando uma data é comparada, um usuário com a data desativada conta como sem dados preenchidos.';
$string['includechildren'] = 'incluindo os filhos (categorias e cursos)';
$string['includeusersmissingdata'] = 'incluir usuários sem dados preenchidos';
$string['includingmissingdatadesc'] = '(incluindo usuários sem dados preenchidos)';
$string['inlast'] = 'Nos últimos';
$string['inlastloggedin'] = 'Usuários que acessaram nos últimos {$a}';
$string['inthefuture'] = 'está no futuro';
$string['inthepast'] = 'está no passado';
$string['invalidfieldvalue'] = 'Valor de campo inválido';
$string['isafter'] = 'é depois de';
$string['isbefore'] = 'é antes de';
$string['ismemberof'] = 'são membros de';
$string['isnotempty'] = 'não está vazio';
$string['isnotmemberof'] = 'não são membros de';
$string['learningplanincludeunlinked'] = 'Incluir planos desvinculados do modelo';
$string['learningplanincludeunlinked_help'] = 'Um plano desvinculado do seu modelo ainda registra o modelo de onde veio. Marque para contar também esses planos.';
$string['learningplanoperator'] = 'Usuários';
$string['learningplanoperator_has'] = 'Com um plano assim';
$string['learningplanoperator_hasnot'] = 'Sem um plano assim';
$string['learningplanstatuses'] = 'Status do plano';
$string['learningplanstatuses_any'] = 'qualquer status';
$string['learningplanstatuses_help'] = 'Os status em que um plano precisa estar para contar. Deixe vazio para qualquer status.';
$string['learningplantemplatemissing'] = 'Modelo ausente (id {$a})';
$string['learningplantemplates'] = 'Modelos de plano de aprendizagem';
$string['learningplantemplates_broken'] = 'Estes modelos de plano de aprendizagem não existem mais (ids): {$a}. Os planos criados a partir deles podem continuar existindo, desvinculados. A regra parou e mantém os membros atuais. Remova-os desta condição, ou escolha outros, para retomá-la.';
$string['learningplantemplates_max'] = 'Escolha no máximo {$a} modelos.';
$string['learningplantemplates_missing'] = 'Um ou mais dos modelos escolhidos não existem mais.';
$string['learningplantemplates_selfsync'] = 'O modelo de plano de aprendizagem {$a} cria planos para os membros da própria coorte desta regra, e o núcleo nunca remove um plano quando um membro sai da coorte, então esta regra nunca poderia tirar um membro de novo. A regra parou e mantém os membros atuais. Remova esta coorte das coortes do modelo, ou escolha outro modelo, para retomá-la.';
$string['learningplanunlinked_description'] = ' (incluindo planos desvinculados dele depois)';
$string['loggedintime'] = 'Usuários que acessaram {$a->operator} {$a->time}';
$string['logical_operator'] = 'Operador lógico';
$string['logical_operator_help'] = 'O operador lógico a ser aplicado às condições desta regra. O operador "AND" significa que o usuário precisa atender a todas as condições para ser adicionado ao coorte. "OR" significa que basta atender a qualquer uma das condições.';
$string['managecohorts'] = 'Gerenciar coortes';
$string['managerules'] = 'Gerenciar regras';
$string['matchingusers'] = 'Usuários correspondentes';
$string['membershiploop'] = 'A regra alterou a participação do usuário {$a->userid} no coorte mais de {$a->limit} vezes ao processar uma única mudança. Provavelmente ela forma um ciclo com outra regra que lê ou preenche os mesmos coortes, por isso foi desabilitada.';
$string['messageprovider:rulebroken'] = 'Uma regra de coorte dinâmico está quebrada e foi desabilitada';
$string['messagerulebroken_action'] = 'Revise a regra, corrija ou remova o que está quebrado e habilite-a novamente:';
$string['messagerulebroken_body'] = 'A regra de coorte dinâmico "{$a}" está quebrada e foi desabilitada. O coorte mantém os membros atuais até que a regra seja corrigida e habilitada novamente.';
$string['messagerulebroken_brokencondition'] = 'Uma das condições se refere a algo que não existe mais ou não é mais permitido, como um curso, papel, coorte ou campo de perfil excluído.';
$string['messagerulebroken_contexturlname'] = 'Regras de coortes dinâmicos';
$string['messagerulebroken_cycle'] = 'Ela alterou a participação do mesmo usuário vezes demais, de um lado para o outro. Provavelmente forma um ciclo com outra regra, por exemplo duas regras cujas condições "Participação em coorte" ou "Campo do coorte" leem os coortes uma da outra.';
$string['messagerulebroken_matchingfailed'] = 'A busca pelos usuários que correspondem a ela falhou. O erro está registrado nos logs do site, nas entradas "Falha na correspondência de usuários" desta regra.';
$string['messagerulebroken_missingcohort'] = 'O coorte que ela preenche não existe mais.';
$string['messagerulebroken_subject'] = 'A regra de coorte dinâmico "{$a}" está quebrada';
$string['missingcourse'] = 'Curso ausente';
$string['missingcoursecat'] = 'Categoria de curso ausente';
$string['missingenrolmentmethod'] = 'Método de inscrição ausente {$a}';
$string['missingrole'] = 'Papel ausente';
$string['missingtag'] = 'Tag ausente {$a}';
$string['name'] = 'Nome da regra';
$string['name_help'] = 'Um nome legível para esta regra.';
$string['never'] = 'Nunca';
$string['neverloggedin'] = 'Usuários que nunca acessaram';
$string['notenrolled'] = 'Não inscritos';
$string['operator'] = 'Operador';
$string['or'] = 'OU';
$string['outofscope'] = 'Não disponível nesta categoria de cursos.';
$string['periodvalue_range'] = 'Informe um número inteiro de 1 a {$a}.';
$string['pleaseselectcohort'] = 'Selecione um coorte';
$string['pleaseselectfield'] = 'Selecione um campo';
$string['pluginname'] = 'Coortes dinâmicos';
$string['privacy:metadata:tool_dynamic_cohorts'] = 'Informações sobre regras criadas ou atualizadas por um usuário';
$string['privacy:metadata:tool_dynamic_cohorts:name'] = 'Nome da regra';
$string['privacy:metadata:tool_dynamic_cohorts:usermodified'] = 'O ID do usuário que criou ou atualizou uma regra';
$string['privacy:metadata:tool_dynamic_cohorts_c'] = 'Informações sobre condições criadas ou atualizadas por um usuário';
$string['privacy:metadata:tool_dynamic_cohorts_c:ruleid'] = 'ID da regra';
$string['privacy:metadata:tool_dynamic_cohorts_c:usermodified'] = 'O ID do usuário que criou ou atualizou uma condição';
$string['processrulestask'] = 'Processar regras de coortes dinâmicos';
$string['profilefield'] = 'Campo do perfil';
$string['realtime'] = 'Processamento em tempo real';
$string['realtime_help'] = 'Se habilitado, a regra é processada de forma síncrona como parte do evento (quando as condições permitem o disparo pelo evento). Use com cautela: o processamento demorado de uma regra bloqueia a interface do usuário.';
$string['realtimedisabledglobally'] = 'Processamento em tempo real desabilitado globalmente';
$string['rule_entity'] = 'Regra de coorte dinâmico';
$string['rule_entity.bulkprocessing'] = 'Processamento em lote';
$string['rule_entity.description'] = 'Descrição';
$string['rule_entity.id'] = 'ID';
$string['rule_entity.name'] = 'Nome';
$string['rule_entity.realtime'] = 'Processamento em tempo real';
$string['rule_entity.status'] = 'Situação';
$string['rulecontext'] = 'Contexto';
$string['rulecycle'] = 'Esta regra formaria um ciclo com outras regras: um coorte que ela lê em uma condição "Participação em coorte" é preenchido por uma regra que, diretamente ou por meio de outras regras, lê o coorte desta regra, e a participação mudaria de um lado para o outro para sempre. Remova essa condição ou altere a outra regra antes.';
$string['ruledisabledpleasereview'] = 'Regras recém-criadas ou atualizadas ficam desabilitadas por padrão. Revise a regra abaixo e habilite-a quando estiver pronta.';
$string['settings:bulkprocessingevents'] = 'Disparar eventos no processamento em lote';
$string['settings:bulkprocessingevents_desc'] = 'Quando habilitado, os eventos \\core\\event\\cohort_member_added e \\core\\event\\cohort_member_removed são disparados para cada usuário que o processamento em lote adiciona ao coorte ou remove dele. Isso reduz o ganho de desempenho do processamento em lote (um evento é criado e disparado por usuário), mas mantém funcionando os plugins e observadores que dependem desses eventos, como a sincronização da inscrição por coorte.';
$string['settings:categoryconditions'] = 'Condições disponíveis em categorias de cursos';
$string['settings:categoryconditions_desc'] = 'As condições que um usuário que gerencia regras em uma categoria de cursos, e não no site inteiro, pode usar. As condições sobre cursos, papéis, coortes, competências e planos de aprendizagem se referem apenas aos daquela categoria, ou às coortes, estruturas e modelos que suas categorias superiores tornam visíveis. As condições sobre atributos do usuário (campos de perfil, campos de perfil personalizados, método de autenticação, último acesso, data de criação e interesses) leem os usuários do site inteiro, por isso seguem as regras do núcleo para mostrar esses atributos: um campo de identidade só onde esse usuário pode vê-lo na categoria, um campo que o site oculta só com moodle/user:viewhiddendetails no site inteiro, e o método de autenticação só com moodle/user:viewalldetails no site inteiro. Condições de outros plugins continuam indisponíveis ali até que deem suporte a isso e sejam marcadas aqui.';
$string['settings:realtime'] = 'Processamento em tempo real';
$string['settings:realtime_desc'] = 'Quando habilitado, regras com condições que permitem o disparo pelo evento são processadas de forma síncrona como parte do evento. Use com cautela: o processamento demorado de uma regra bloqueia a interface do usuário.';
$string['settings:releasemembers'] = 'Liberar membros';
$string['settings:releasemembers_desc'] = 'Se habilitado, todos os membros são removidos do coorte assim que ele deixa de ser gerenciado pelo plugin (por exemplo, quando a regra é excluída ou o coorte da regra é alterado). <br/> Observe: nenhum evento cohort_member_removed é disparado quando os membros são liberados do coorte. Caso contrário, a regra é processada via cron.';
$string['tags_max'] = 'Escolha no máximo {$a} tags.';
$string['task_notify_rule_broken'] = 'Alertar os gestores de uma regra de coorte dinâmico quebrada';
$string['task_process_rule'] = 'Processar uma regra de coorte dinâmico';
$string['usercreated'] = 'O usuário foi criado';
$string['usercreatedin'] = 'Usuários criados nos últimos {$a}';
$string['usercreatedtime'] = 'Usuários criados {$a->operator} {$a->time}';
$string['userlastlogin'] = 'Último acesso do usuário';
