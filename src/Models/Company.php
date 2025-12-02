<?php

namespace App\Models;

use App\Services\Database;

/**
 * Company model for Genuka company data
 */
class Company
{
    public string $id;
    public ?string $handle = null;
    public string $name;
    public ?string $description = null;
    public ?string $logo_url = null;
    public ?string $authorization_code = null;
    public ?string $access_token = null;
    public ?string $refresh_token = null;
    public ?string $token_expires_at = null;
    public ?string $phone = null;
    public ?string $created_at = null;
    public ?string $updated_at = null;

    /**
     * Find company by ID
     */
    public static function find(string $id): ?self
    {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM companies WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();

        if (!$row) {
            return null;
        }

        return self::fromArray($row);
    }

    /**
     * Find company by handle
     */
    public static function findByHandle(string $handle): ?self
    {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM companies WHERE handle = ?");
        $stmt->execute([$handle]);
        $row = $stmt->fetch();

        if (!$row) {
            return null;
        }

        return self::fromArray($row);
    }

    /**
     * Create or update company
     * @param array $data
     */
    public static function upsert(array $data): self
    {
        $db = Database::getConnection();

        $existing = self::find($data["id"]);

        if ($existing) {
            // Update
            $sql = "UPDATE companies SET
                handle = :handle,
                name = :name,
                description = :description,
                logo_url = :logo_url,
                authorization_code = :authorization_code,
                access_token = :access_token,
                refresh_token = :refresh_token,
                token_expires_at = :token_expires_at,
                phone = :phone,
                updated_at = :updated_at
                WHERE id = :id";

            $stmt = $db->prepare($sql);
            $stmt->execute([
                ":id" => $data["id"],
                ":handle" => $data["handle"] ?? $existing->handle,
                ":name" => $data["name"] ?? $existing->name,
                ":description" =>
                    $data["description"] ?? $existing->description,
                ":logo_url" => $data["logo_url"] ?? $existing->logo_url,
                ":authorization_code" =>
                    $data["authorization_code"] ??
                    $existing->authorization_code,
                ":access_token" =>
                    $data["access_token"] ?? $existing->access_token,
                ":refresh_token" =>
                    $data["refresh_token"] ?? $existing->refresh_token,
                ":token_expires_at" =>
                    $data["token_expires_at"] ?? $existing->token_expires_at,
                ":phone" => $data["phone"] ?? $existing->phone,
                ":updated_at" => date("Y-m-d H:i:s"),
            ]);
        } else {
            // Insert
            $sql = "INSERT INTO companies (id, handle, name, description, logo_url, authorization_code, access_token, refresh_token, token_expires_at, phone, created_at, updated_at)
                VALUES (:id, :handle, :name, :description, :logo_url, :authorization_code, :access_token, :refresh_token, :token_expires_at, :phone, :created_at, :updated_at)";

            $now = date("Y-m-d H:i:s");
            $stmt = $db->prepare($sql);
            $stmt->execute([
                ":id" => $data["id"],
                ":handle" => $data["handle"] ?? null,
                ":name" => $data["name"],
                ":description" => $data["description"] ?? null,
                ":logo_url" => $data["logo_url"] ?? null,
                ":authorization_code" => $data["authorization_code"] ?? null,
                ":access_token" => $data["access_token"] ?? null,
                ":refresh_token" => $data["refresh_token"] ?? null,
                ":token_expires_at" => $data["token_expires_at"] ?? null,
                ":phone" => $data["phone"] ?? null,
                ":created_at" => $now,
                ":updated_at" => $now,
            ]);
        }

        return self::find($data["id"]);
    }

    /**
     * Update company
     * @param array $data
     *
     * @return self
     */
    public function update(array $data): self
    {
        $data["id"] = $this->id;
        return self::upsert($data);
    }

    /**
     * Delete company
     * @param string $id
     */
    public static function delete(string $id): bool
    {
        $db = Database::getConnection();
        $stmt = $db->prepare("DELETE FROM companies WHERE id = ?");
        return $stmt->execute([$id]);
    }

    /**
     * Create Company from array
     *
     * @param array $row
     */
    private static function fromArray(array $row): self
    {
        $company = new self();
        $company->id = $row["id"];
        $company->handle = $row["handle"];
        $company->name = $row["name"];
        $company->description = $row["description"];
        $company->logo_url = $row["logo_url"];
        $company->authorization_code = $row["authorization_code"];
        $company->access_token = $row["access_token"];
        $company->refresh_token = $row["refresh_token"];
        $company->token_expires_at = $row["token_expires_at"];
        $company->phone = $row["phone"];
        $company->created_at = $row["created_at"];
        $company->updated_at = $row["updated_at"];

        return $company;
    }

    /**
     * Convert to array (for JSON response)
     *
     * @return array<int, string>
     */
    public function toArray(): array
    {
        return [
            "id" => $this->id,
            "handle" => $this->handle,
            "name" => $this->name,
            "description" => $this->description,
            "logo_url" => $this->logo_url,
            "phone" => $this->phone,
            "created_at" => $this->created_at,
            "updated_at" => $this->updated_at,
        ];
    }
}
