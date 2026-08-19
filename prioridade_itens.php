<?php
// ============================================================
// Prioridade de cada item da seção "Quanto ao veículo", baseada
// nos critérios de vistoria veicular do DETRAN:
//
// - CRÍTICO: itens de segurança que o DETRAN trata como motivo
//   de reprovação imediata (freios, pneus, suspensão, cinto de
//   segurança, iluminação/sinalização, visibilidade, placa).
// - MODERADO: itens mecânicos/administrativos relevantes, mas
//   que não colocam a segurança em risco imediato sozinhos
//   (fluidos, equipamentos de emergência, integridade do baú).
// - BAIXO: itens cosméticos ou de conforto, sem relação direta
//   com segurança ou legalidade (limpeza, acabamento, estética).
//
// Usado para calcular o status geral do checklist de forma
// ponderada, em vez de tratar todo item como igualmente grave.
// ============================================================

return [
    'Condições gerais' => [
        'Lataria'            => 'baixo',
        'Cabine'             => 'baixo',
        'Baú — adesivo'      => 'baixo',
        'Baú — furo'         => 'moderado',
        'Baú — trava'        => 'moderado',
    ],
    'Condições gerais internas' => [
        'Bancada'                 => 'baixo',
        'Tapete'                  => 'baixo',
        'Forros'                  => 'baixo',
        'Painéis'                 => 'baixo',
        'Limpeza'                 => 'baixo',
        'Volante'                 => 'critico',
        'Cinto de segurança'      => 'critico',
        'Extintor de incêndio'    => 'moderado',
        'Marcadores do painel'    => 'baixo',
    ],
    'Condições de rodagem' => [
        'Pneus dianteiros'            => 'critico',
        'Pneus traseiros'             => 'critico',
        'Rodas'                       => 'moderado',
        'Pressão de ar'               => 'critico',
        'Estepe'                      => 'moderado',
        'Triângulo'                   => 'moderado',
        'Macaco'                      => 'moderado',
        'Carrinho'                    => 'baixo',
        'Chave de roda (conforme?)'   => 'moderado',
    ],
    'Sistema de suspensão' => [
        'Amortecedores'  => 'critico',
        'Molas'          => 'critico',
        'Buchas'         => 'moderado',
        'Articulações'   => 'moderado',
    ],
    'Freios' => [
        'Freio de mão'            => 'critico',
        'Freio de estacionamento' => 'critico',
    ],
    'Fluidos e lubrificantes' => [
        'Óleo do motor'    => 'moderado',
        'Água do radiador' => 'moderado',
        'Fluido de freio'  => 'critico',
    ],
    'Itens diversos' => [
        'As lanternas dianteiras estão em boas condições?'          => 'critico',
        'As lanternas traseiras estão em boas condições?'           => 'critico',
        'As setas estão funcionando normalmente?'                   => 'critico',
        'O pisca-alerta está funcionando normalmente?'               => 'moderado',
        'A buzina está funcionando normalmente?'                     => 'moderado',
        'As portas estão fechando corretamente?'                     => 'moderado',
        'O para-brisa encontra-se sem trincas?'                      => 'critico',
        'Os limpadores de para-brisa estão funcionando normalmente?' => 'moderado',
        'O para-choque encontra-se bem fixado?'                      => 'baixo',
        'Faixa refletiva fixada?'                                    => 'critico',
        'A placa está lisa e nítida?'                                => 'moderado',
        'A placa possui lacre?'                                      => 'moderado',
        'Os retrovisores estão em bom estado?'                       => 'critico',
    ],
];
