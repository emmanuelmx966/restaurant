<?php
/**
 * CIG RESTAURANT - Sistema de Gestión Integral
 * Copyright (c) 2026-Emmanuel Caballero De La Rosa. Todos los derechos reservados.
 * Ubicación: Tijuana, Baja California, México.
 * Contacto: caballeroemanuel966@gmail.com | emmanuel@emmanuel-mx.com
 * ADVERTENCIA LEGAL DE PROPIEDAD EXCLUSIVA: El uso de la denominación "CIG" o cualquier
 * mención a esta organización no figura en una cesión directa de derechos. Emmanuel
 * Caballero De La Rosa es el único y absoluto propietario de todos los derechos de autor,
 * propiedad intelectual y activos derivados de este sistema. Cualquier transferencia solo
 * es posible mediante procesos legales aplicables. El uso, copia, modificación o
 * distribución no autorizada está estrictamente prohibida.
 * @version 0.1.0
 * @creation date 2026-12-30
 * @latest edition 2026-12-30
 */

declare(strict_types=1);

namespace Cig\Modules\Promociones;

use Cig\Core\Database\BaseRepository;
use Cig\Core\Database\DatabaseInterface;
use Cig\Core\Database\QueryBuilder;
use function Cig\Core\new_id;

/**
 * Repositorio del modulo Promociones. Tabla principal: promociones; tambien
 * administra reglas_promocion (ambas de la migracion 012_promociones.sql).
 *
 * El estado VENCIDA lo calcula el sistema: marcarVencidas() pasa a VENCIDA
 * toda promocion ACTIVA cuya fecha_fin ya paso (se invoca desde el listado).
 */
final class PromocionesRepository extends BaseRepository
{
    public function __construct(DatabaseInterface $db, QueryBuilder $qb)
    {
        parent::__construct($db, $qb, 'promociones');
    }

    /**
     * Promociones activo = 1 Y estado = 'ACTIVA' (la vigencia de fechas la
     * evalua el servicio contra el instante solicitado).
     *
     * @return array<int, array<string, mixed>>
     */
    public function activas(): array
    {
        return $this->findBy(['activo' => 1, 'estado' => 'ACTIVA'], ['fecha_inicio' => 'DESC']);
    }

    /**
     * Reglas de una promocion (todas; la evaluacion ignora las inactivas).
     *
     * @return array<int, array<string, mixed>>
     */
    public function reglasDe(string $promocionId): array
    {
        [$sql, $params] = $this->qb->select(
            'reglas_promocion',
            ['*'],
            ['promocion_id' => $promocionId],
            ['tipo' => 'ASC']
        );
        return $this->db->query($sql, $params);
    }

    /**
     * Inserta una regla de promocion.
     *
     * @param array<string, mixed> $data
     */
    public function insertarRegla(array $data): string
    {
        [$sql, $params] = $this->qb->insert('reglas_promocion', $data);
        $this->db->execute($sql, $params);
        return (string) $data['id'];
    }

    /**
     * Reemplaza TODAS las reglas de la promocion. DEBE llamarse dentro de la
     * transaccion del servicio (delete + inserts atomicos).
     *
     * @param array<int, array<string, mixed>> $reglas Cada regla: tipo, valor_id?, valor, activo.
     */
    public function reemplazarReglas(string $promocionId, array $reglas): void
    {
        [$sqlDelete, $paramsDelete] = $this->qb->delete('reglas_promocion', ['promocion_id' => $promocionId]);
        $this->db->execute($sqlDelete, $paramsDelete);

        foreach ($reglas as $regla) {
            $this->insertarRegla([
                'id' => new_id(),
                'promocion_id' => $promocionId,
                'tipo' => $regla['tipo'],
                'valor_id' => $regla['valor_id'] ?? null,
                'valor' => (string) $regla['valor'],
                'activo' => ($regla['activo'] ?? true) ? 1 : 0,
            ]);
        }
    }

    /**
     * Estado VENCIDA calculado por el sistema: promociones ACTIVA con
     * fecha_fin anterior al corte pasan a VENCIDA. $corte lo aporta el
     * servicio con el reloj de la aplicacion (now_utc). Devuelve las filas
     * actualizadas.
     */
    public function marcarVencidas(string $corte): int
    {
        return $this->updateWhere(
            ['estado' => 'ACTIVA', 'fecha_fin <' => $corte],
            ['estado' => 'VENCIDA']
        );
    }

    /** Promocion por nombre exacto (unicidad de negocio) o null. @return array<string, mixed>|null */
    public function porNombre(string $nombre): ?array
    {
        return $this->findOneBy(['nombre' => $nombre]);
    }
}
