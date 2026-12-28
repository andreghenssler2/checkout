<?php

declare(strict_types=1);

final class OfertaRepository
{
    public const CATEGORIES = [
        'Local',
        'Sinodal',
        'Nacional',
        'Especial',
    ];

    public static function categories(): array
    {
        return self::CATEGORIES;
    }

    /** Aplica as mesmas regras na grade, no histórico e nos links diretos. */
    private static function visibility(bool $history = false): string
    {
        if (!PublicationService::hasColumn('ofertas', 'ativo')) {
            throw new RuntimeException('Não foi possível verificar a estrutura da tabela de ofertas.');
        }

        if (!PublicationService::hasColumn('ofertas', 'status_publicacao')) {
            return 'ativo=1';
        }

        PublicationService::syncDue();

        return $history
            ? "ativo=1 AND status_publicacao IN ('Publicado','Encerrado')"
            : "ativo=1 AND status_publicacao='Publicado'";
    }

    private static function nextMonthStart(int $year, int $month): string
    {
        return (new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month)))
            ->modify('first day of next month')
            ->format('Y-m-d H:i:s');
    }

    /** Todas as ofertas disponíveis cuja data inicial pertence ao mês. */
    public static function activeForMonth(int $year, int $month): array
    {
        $visibility = self::visibility();
        $stmt = Database::connection()->prepare(
            "SELECT o.*
             FROM ofertas o
             WHERE {$visibility}
               AND o.data_inicio IS NOT NULL
               AND o.data_inicio >= :inicioMes
               AND o.data_inicio < :proximoMes
               AND (
                    o.data_fim IS NULL
                    OR o.data_fim > NOW()
               )
             ORDER BY o.data_inicio ASC,o.idOferta ASC"
        );

        $stmt->execute([
            ':inicioMes' => sprintf('%04d-%02d-01 00:00:00', $year, $month),
            ':proximoMes' => self::nextMonthStart($year, $month),
        ]);

        return $stmt->fetchAll();
    }

    /**
     * Próximas Ofertas após o fim do mês atual.
     * Ofertas já exibidas na primeira seção podem ser excluídas.
     */
    public static function upcomingAfterMonth(
        int $year,
        int $month,
        array $excludeIds = [],
        int $limit = 4
    ): array {
        $limit = max(1, min(50, $limit));

        $conditions = [
            self::visibility(),
            'o.data_inicio >= :proximoMes',
            '(o.data_fim IS NULL OR o.data_fim > NOW())',
        ];

        $params = [
            ':proximoMes' => self::nextMonthStart($year, $month),
        ];

        $ids = array_values(
            array_unique(
                array_filter(
                    array_map(
                        'intval',
                        $excludeIds
                    ),
                    static fn (int $id): bool =>
                        $id > 0
                )
            )
        );

        if ($ids) {
            $placeholders = [];

            foreach ($ids as $index => $id) {
                $key = ':exclude' . $index;
                $placeholders[] = $key;
                $params[$key] = $id;
            }

            $conditions[] =
                'o.idOferta NOT IN ('
                . implode(',', $placeholders)
                . ')';
        }

        $stmt = Database::connection()->prepare(
            "SELECT o.*
             FROM ofertas o
             WHERE " . implode(' AND ', $conditions) . "
             ORDER BY o.data_inicio ASC,o.idOferta ASC
             LIMIT {$limit}"
        );

        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * Caso não haja Ofertas futuras com data de início, retorna outras
     * Ofertas ativas que ainda não estejam na seção principal.
     */
    public static function otherActive(
        array $excludeIds = [],
        int $limit = 12
    ): array {
        $limit = max(1, min(50, $limit));

        $conditions = [
            self::visibility(),
            '(o.data_inicio IS NULL OR o.data_inicio <= NOW())',
            '(o.data_fim IS NULL OR o.data_fim > NOW())',
        ];

        $params = [];

        $ids = array_values(
            array_unique(
                array_filter(
                    array_map(
                        'intval',
                        $excludeIds
                    ),
                    static fn (int $id): bool =>
                        $id > 0
                )
            )
        );

        if ($ids) {
            $placeholders = [];

            foreach ($ids as $index => $id) {
                $key = ':other' . $index;
                $placeholders[] = $key;
                $params[$key] = $id;
            }

            $conditions[] =
                'o.idOferta NOT IN ('
                . implode(',', $placeholders)
                . ')';
        }

        $stmt = Database::connection()->prepare(
            "SELECT o.*
             FROM ofertas o
             WHERE " . implode(' AND ', $conditions) . "
             ORDER BY
                CASE
                    WHEN o.data_fim IS NULL THEN 1
                    ELSE 0
                END,
                o.data_fim ASC,
                o.idOferta DESC
             LIMIT {$limit}"
        );

        $stmt->execute($params);

        return $stmt->fetchAll();
    }


    /**
     * Ofertas anteriores:
     * qualquer Oferta cuja data inicial já passou.
     *
     * A Oferta pode ainda estar ativa para acesso direto/pagamento;
     * esta classificação serve apenas para a organização do index.
     */
    public static function previousOffers(
        int $year,
        int $month,
        array $excludeIds = [],
        int $limit = 12
    ): array {
        $limit = max(1, min(50, $limit));

        $monthStart = sprintf(
            '%04d-%02d-01 00:00:00',
            $year,
            $month
        );

        /*
         * "Ofertas anteriores" são as que começaram ANTES do primeiro
         * dia do mês atual.
         *
         * Ex.: em agosto:
         * - 08/08 -> continua em "Agosto";
         * - 01/07 -> vai para "Ofertas anteriores".
         *
         * Como em todo o index, ofertas já encerradas ficam ocultas.
         */
        $conditions = [
            self::visibility(),
            'o.data_inicio IS NOT NULL',
            'o.data_inicio < :inicioMes',
            '(o.data_fim IS NULL OR o.data_fim > NOW())',
        ];

        $params = [
            ':inicioMes' => $monthStart,
        ];

        $ids = array_values(
            array_unique(
                array_filter(
                    array_map(
                        'intval',
                        $excludeIds
                    ),
                    static fn (int $id): bool =>
                        $id > 0
                )
            )
        );

        if ($ids) {
            $placeholders = [];

            foreach ($ids as $index => $id) {
                $key = ':previous' . $index;
                $placeholders[] = $key;
                $params[$key] = $id;
            }

            $conditions[] =
                'o.idOferta NOT IN ('
                . implode(',', $placeholders)
                . ')';
        }

        $stmt = Database::connection()->prepare(
            "SELECT o.*
             FROM ofertas o
             WHERE " . implode(' AND ', $conditions) . "
             ORDER BY o.data_inicio DESC,o.idOferta DESC
             LIMIT {$limit}"
        );

        $stmt->execute($params);

        return $stmt->fetchAll();
    }


    /**
     * Anos disponíveis no histórico público de Ofertas anteriores.
     */
    public static function previousYears(): array
    {
        $visibility = self::visibility(true);
        $stmt = Database::connection()->query(
            "SELECT DISTINCT YEAR(data_inicio) AS ano
             FROM ofertas
             WHERE {$visibility}
               AND data_inicio IS NOT NULL
               AND data_inicio < DATE_FORMAT(NOW(),'%Y-%m-01 00:00:00')
             ORDER BY ano DESC"
        );

        return array_values(
            array_filter(
                array_map(
                    static fn (array $row): int =>
                        (int)($row['ano'] ?? 0),
                    $stmt->fetchAll()
                ),
                static fn (int $year): bool =>
                    $year >= 2000 && $year <= 2100
            )
        );
    }

    /**
     * Histórico público paginado das Ofertas anteriores.
     *
     * Filtros suportados:
     * - ano
     * - categoria
     */
    public static function previousFiltered(
        int $year,
        int $month,
        ?int $filterYear = null,
        ?string $category = null,
        int $page = 1,
        int $perPage = 12
    ): array {
        $monthStart = sprintf(
            '%04d-%02d-01 00:00:00',
            $year,
            $month
        );

        $page = max(1, $page);
        $perPage = max(4, min(48, $perPage));

        $conditions = [
            self::visibility(true),
            'o.data_inicio IS NOT NULL',
            'o.data_inicio < :inicioMes',
        ];

        $params = [
            ':inicioMes' => $monthStart,
        ];

        if (
            $filterYear !== null
            && $filterYear >= 2000
            && $filterYear <= 2100
        ) {
            $conditions[] = 'YEAR(o.data_inicio)=:ano';
            $params[':ano'] = $filterYear;
        }

        if (
            $category !== null
            && in_array($category, self::CATEGORIES, true)
        ) {
            $conditions[] = 'o.categoria=:categoria';
            $params[':categoria'] = $category;
        }

        $where = implode(' AND ', $conditions);

        $countStmt = Database::connection()->prepare(
            "SELECT COUNT(*)
             FROM ofertas o
             WHERE {$where}"
        );

        $countStmt->execute($params);
        $total = (int)$countStmt->fetchColumn();

        $totalPages = max(
            1,
            (int)ceil($total / $perPage)
        );

        if ($page > $totalPages) {
            $page = $totalPages;
        }

        $offset = ($page - 1) * $perPage;

        $stmt = Database::connection()->prepare(
            "SELECT o.*
             FROM ofertas o
             WHERE {$where}
             ORDER BY o.data_inicio DESC,o.idOferta DESC
             LIMIT {$perPage}
             OFFSET {$offset}"
        );

        $stmt->execute($params);

        return [
            'items' => $stmt->fetchAll(),
            'total' => $total,
            'page' => $page,
            'perPage' => $perPage,
            'totalPages' => $totalPages,
        ];
    }

    public static function categoryLabel(
        mixed $category
    ): string {
        $category = trim((string)$category);

        return in_array(
            $category,
            self::CATEGORIES,
            true
        )
            ? $category
            : 'Local';
    }

    public static function active(): array
    {
        /*
         * Para Ofertas, data_inicio organiza a exibição no index,
         * mas NÃO bloqueia o recebimento antecipado de doações.
         *
         * Uma Oferta ativa pode receber doações antes da data inicial.
         * Somente data_fim encerra o recebimento.
         */
        $visibility = self::visibility();
        $globalMinimum = SiteSettings::configuredOfferMinimum();
        $floor = $globalMinimum === null
            ? 'GREATEST(CAST(:minimum AS DECIMAL(10,2)), o.valor_minimo)' : ':minimum';
        $sql = "SELECT o.*,
                    (SELECT MIN(valor)
                     FROM ofertas_valores v
                     WHERE v.idOferta=o.idOferta
                       AND v.ativo=1 AND v.valor >= {$floor}) AS menorValor
                FROM ofertas o
                WHERE {$visibility}
                  AND (o.data_fim IS NULL OR o.data_fim > NOW())
                ORDER BY o.criadoEm DESC";

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute([':minimum' => $globalMinimum ?? APP_MIN_OFFER]);
        return $stmt->fetchAll();
    }

    public static function all(
        ?int $year = null
    ): array {
        $sql = 'SELECT * FROM ofertas';
        $params = [];

        if ($year !== null && $year >= 2000 && $year <= 2100) {
            $sql .= ' WHERE YEAR(COALESCE(data_inicio,criadoEm))=:ano';
            $params[':ano'] = $year;
        }

        $sql .= ' ORDER BY COALESCE(data_inicio,criadoEm) DESC, idOferta DESC';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    public static function years(): array
    {
        $stmt = Database::connection()->query(
            "SELECT DISTINCT
                YEAR(COALESCE(data_inicio,criadoEm)) AS ano
             FROM ofertas
             WHERE COALESCE(data_inicio,criadoEm) IS NOT NULL
             ORDER BY ano DESC"
        );

        return array_values(
            array_filter(
                array_map(
                    static fn (array $row): int =>
                        (int)($row['ano'] ?? 0),
                    $stmt->fetchAll()
                ),
                static fn (int $year): bool =>
                    $year >= 2000 && $year <= 2100
            )
        );
    }

    public static function bySlug(
        string $slug,
        bool $onlyActive = true
    ): ?array {
        $sql = 'SELECT * FROM ofertas WHERE slug=:slug';

        if ($onlyActive) {
            /*
             * data_inicio não bloqueia o acesso público.
             * Ela serve para classificar a Oferta no index.
             */
            $visibility = self::visibility();
            $sql .= "
                AND {$visibility}
                AND (
                    data_fim IS NULL
                    OR data_fim > NOW()
                )
            ";
        }

        $sql .= ' LIMIT 1';

        $stmt = Database::connection()->prepare($sql);
        $stmt->execute([
            ':slug' => $slug,
        ]);

        $row = $stmt->fetch();

        return $row ?: null;
    }

public static function amountRaised(
    int $id
): float {
    $stmt = Database::connection()->prepare(
        "SELECT COALESCE(
            SUM(
                GREATEST(
                    0,
                    p.valor
                    - COALESCE(
                        (
                            SELECT SUM(e.valor)
                            FROM pagamentos_estornos e
                            WHERE e.idPagamento=p.idPagamento
                              AND e.status NOT IN ('Erro','Cancelado')
                        ),
                        0
                    )
                )
            ),
            0
         )
         FROM pagamentos p
         WHERE p.idOferta=:id
           AND p.status IN (
                'Pago',
                'ParcialmenteEstornado'
           )"
    );
    $stmt->execute([':id' => $id]);

    return round(
        (float)$stmt->fetchColumn(),
        2
    );
}

    public static function find(int $id): ?array
    {
        $stmt=Database::connection()->prepare('SELECT * FROM ofertas WHERE idOferta=:id LIMIT 1'); $stmt->execute([':id'=>$id]); $r=$stmt->fetch(); return $r?:null;
    }

    public static function values(int $id): array
    {
        $stmt=Database::connection()->prepare('SELECT * FROM ofertas_valores WHERE idOferta=:id AND ativo=1 ORDER BY ordem, valor'); $stmt->execute([':id'=>$id]); return $stmt->fetchAll();
    }

    /** Mostra ao administrador quais ofertas ficariam sem nenhum valor disponível. */
    public static function fixedOfferLimits(): array
    {
        $filter = '';
        if (PublicationService::hasColumn('ofertas', 'status_publicacao')) {
            $filter .= " AND o.status_publicacao IN ('Publicado','Agendado')";
        }
        if (PublicationService::hasColumn('ofertas', 'encerrar_em')) {
            $filter .= ' AND (o.encerrar_em IS NULL OR o.encerrar_em > NOW())';
        }

        return Database::connection()->query(
            "SELECT o.idOferta, o.titulo, COALESCE(MAX(v.valor), 0) AS maior_valor
               FROM ofertas o
               LEFT JOIN ofertas_valores v ON v.idOferta=o.idOferta AND v.ativo=1
              WHERE o.ativo=1 AND o.permitir_valor_livre=0
                AND (o.data_fim IS NULL OR o.data_fim > NOW()) {$filter}
              GROUP BY o.idOferta, o.titulo
              ORDER BY o.titulo, o.idOferta"
        )->fetchAll();
    }

    public static function save(array $d): int
    {
        $db=Database::connection();
        $id=(int)($d['idOferta']??0);
        $min = SiteSettings::minimumOffer($id > 0 ? self::find($id) : null);
        // Guarda também as opções temporariamente ocultas para permitir baixar o mínimo.
        $values = array_values(array_unique(array_map(
            [OfferAmount::class, 'parse'], $d['valores'] ?? []
        )));
        if (!empty($d['ativo']) && empty($d['permitir_valor_livre'])
            && ($d['status_publicacao'] ?? '') !== 'Rascunho'
            && (!$values || max($values) < $min)) {
            throw new InvalidArgumentException(
                'Inclua um valor fixo de pelo menos ' . Support::money($min)
                . ' ou habilite a opção “Permitir outro valor”.'
            );
        }

        $titulo=trim((string)($d['titulo']??''));
        if ($titulo==='') {
            throw new InvalidArgumentException('Informe o título da oferta.');
        }

        $categoria=trim((string)($d['categoria']??''));
        if (!in_array($categoria,self::CATEGORIES,true)) {
            throw new InvalidArgumentException(
                'Selecione uma categoria válida para a oferta.'
            );
        }

        /*
         * O slug da Oferta é sempre gerado pelo nome/título.
         * Ex.: "Missão no Sínodo Mato Grosso"
         *      -> missao-no-sinodo-mato-grosso
         */
        $slug=Support::slug($titulo);
        if ($slug==='') {
            throw new InvalidArgumentException('Não foi possível gerar o endereço da oferta.');
        }

        $base=$slug; $n=1;
        while (self::slugExists($slug,$id)) $slug=$base.'-'.(++$n);

        $params=[
            ':titulo'=>$titulo, ':slug'=>$slug, ':categoria'=>$categoria,
            ':descricao'=>trim((string)($d['descricao']??''))?:null,
            ':imagem'=>$d['imagem']??null, ':data_inicio'=>self::dt($d['data_inicio']??null), ':data_fim'=>self::dt($d['data_fim']??null),
            ':valor_minimo'=>$min,
            ':meta_arrecadacao'=>Support::decimal($d['meta_arrecadacao']??0)>0
                ? Support::decimal($d['meta_arrecadacao'])
                : null,
            ':meta_publica'=>!empty($d['meta_publica'])?1:0,
            ':prestacao_publica'=>!empty($d['prestacao_publica'])?1:0,
            ':prestacao_titulo'=>trim((string)($d['prestacao_titulo']??''))!==''?mb_substr(trim((string)$d['prestacao_titulo']),0,180):null,
            ':prestacao_texto'=>trim((string)($d['prestacao_texto']??''))!==''?(string)$d['prestacao_texto']:null,
            ':prestacao_valor'=>Support::decimal($d['prestacao_valor']??0)>0?Support::decimal($d['prestacao_valor']):null,
            ':prestacao_publicada_em'=>!empty($d['prestacao_publica'])?date('Y-m-d H:i:s'):null,
            ':permitir_valor_livre'=>!empty($d['permitir_valor_livre'])?1:0,
            ':permitir_anonimo'=>!empty($d['permitir_anonimo'])?1:0,
            ':recorrencia_ativa'=>!empty($d['recorrencia_ativa'])?1:0,
            ':parcelas_maximas'=>max(1,min(12,(int)($d['parcelas_maximas']??1))),
            ':pix_ativo'=>!empty($d['pix_ativo'])?1:0,
            ':cartao_ativo'=>!empty($d['cartao_ativo'])?1:0,
            ':boleto_ativo'=>!empty($d['boleto_ativo'])?1:0,
            ':ativo'=>!empty($d['ativo'])?1:0,
        ];

        // Formulários antigos não têm controles de publicação. Ao editar,
        // mantenha o estado gravado se o formulário não enviou esses campos.
        if (array_key_exists('status_publicacao', $d)) {
            [$status, $publishAt, $closeAt] = PublicationService::normalize(
                (string)$d['status_publicacao'],
                $d['publicar_em'] ?? null,
                $d['encerrar_em'] ?? null
            );
            $hasStatus = PublicationService::hasColumn('ofertas', 'status_publicacao');
            $hasPublish = PublicationService::hasColumn('ofertas', 'publicar_em');
            $hasClose = PublicationService::hasColumn('ofertas', 'encerrar_em');

            if (($publishAt !== null && (!$hasStatus || !$hasPublish))
                || ($closeAt !== null && (!$hasStatus || !$hasClose))) {
                throw new InvalidArgumentException(
                    'O banco desta instalação não permite agendar a publicação ou o encerramento.'
                );
            }

            if ($hasStatus) {
                $params[':status_publicacao'] = $status;
                if ($hasPublish) {
                    $params[':publicar_em'] = $publishAt;
                }
                if ($hasClose) {
                    $params[':encerrar_em'] = $closeAt;
                }
            } elseif ($status !== 'Publicado') {
                // Uma cópia em rascunho nunca deve ficar visível por acidente.
                $params[':ativo'] = 0;
            }
        }

        if (!$params[':pix_ativo'] && !$params[':cartao_ativo'] && !$params[':boleto_ativo']) throw new InvalidArgumentException('Habilite PIX, Cartão de Crédito e/ou Boleto.');
        // Apenas as chaves definidas acima entram no SQL. Todos os valores
        // recebidos do formulário continuam vinculados pelo PDO.
        $keys = array_keys($params);
        $columns = array_map(static fn (string $key): string => substr($key, 1), $keys);
        $db->beginTransaction();
        try {
            if ($id > 0) {
                $assignments = array_map(
                    static fn (string $name): string => $name . '=:' . $name,
                    $columns
                );
                $params[':id'] = $id;
                $db->prepare(
                    'UPDATE ofertas SET ' . implode(',', $assignments) . ' WHERE idOferta=:id'
                )->execute($params);
            } else {
                $db->prepare(
                    'INSERT INTO ofertas (' . implode(',', $columns) . ') VALUES ('
                    . implode(',', $keys) . ')'
                )->execute($params);
                $id=(int)$db->lastInsertId();
            }
            $db->prepare('DELETE FROM ofertas_valores WHERE idOferta=:id')->execute([':id'=>$id]);
            foreach ($values as $order => $v) {
                $db->prepare('INSERT INTO ofertas_valores (idOferta,valor,ordem,ativo) VALUES (:id,:v,:o,1)')->execute([':id'=>$id,':v'=>$v,':o'=>$order]);
            }
            /*
             * O link curto é criado dentro da mesma transação.
             * Assim toda Oferta salva já possui um código único.
             */
            ShortUrlService::ensure(
                ShortUrlService::TYPE_OFFER,
                $id
            );

            $db->commit();
            return $id;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

public static function duplicate(int $id): int
{
    $source = self::find($id);

    if (!$source) {
        throw new RuntimeException('Oferta não encontrada.');
    }

    $values = array_column(
        self::values($id),
        'valor'
    );

    return self::save([
        'titulo' => 'Cópia de ' . (string)$source['titulo'],
        'categoria' => $source['categoria'] ?? 'Local',
        'descricao' => $source['descricao'] ?? '',
        'imagem' => $source['imagem'] ?? null,
        'data_inicio' => $source['data_inicio'] ?? null,
        'data_fim' => $source['data_fim'] ?? null,
        'meta_arrecadacao' => $source['meta_arrecadacao'] ?? null,
        'meta_publica' => 0,
        'prestacao_publica' => 0,
        'prestacao_titulo' => null,
        'prestacao_texto' => null,
        'prestacao_valor' => null,
        'permitir_valor_livre' => !empty($source['permitir_valor_livre']),
        'permitir_anonimo' => !empty($source['permitir_anonimo']),
        'recorrencia_ativa' => !empty($source['recorrencia_ativa']),
        'parcelas_maximas' => $source['parcelas_maximas'] ?? 1,
        'pix_ativo' => !empty($source['pix_ativo']),
        'cartao_ativo' => !empty($source['cartao_ativo']),
        'boleto_ativo' => !empty($source['boleto_ativo']),
        'ativo' => 1,
        'status_publicacao' => 'Rascunho',
        'publicar_em' => null,
        'encerrar_em' => null,
        'valores' => $values,
    ]);
}

    private static function slugExists(string $slug,int $ignore=0): bool
    {
        $sql='SELECT 1 FROM ofertas WHERE slug=:s'; $p=[':s'=>$slug]; if($ignore>0){$sql.=' AND idOferta<>:i';$p[':i']=$ignore;} $sql.=' LIMIT 1';
        $st=Database::connection()->prepare($sql);$st->execute($p);return(bool)$st->fetchColumn();
    }
    private static function dt(mixed $v): ?string { $v=trim((string)$v); if($v==='')return null; $v=str_replace('T',' ',$v); return strlen($v)===16?$v.':00':$v; }
}
