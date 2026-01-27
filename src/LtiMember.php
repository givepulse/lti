<?php

namespace Packback\Lti1p3;

/**
 * Represents a member from the LTI Names and Role Provisioning Service (NRPS)
 * 
 * This class provides a structured representation of the member data returned
 * from the NRPS membership endpoint.
 * 
 * @see https://www.imsglobal.org/spec/lti-nrps/v2p0
 */
class LtiMember
{
    /**
     * @param string $userId Required: The user_id (sub claim) - unique identifier
     * @param array $roles Required: Array of role URIs
     * @param string $status Member status: Active, Inactive, or Deleted
     * @param string|null $name Full name (may not be provided due to privacy)
     * @param string|null $givenName First/given name
     * @param string|null $familyName Last/family name
     * @param string|null $middleName Middle name
     * @param string|null $email Email address
     * @param string|null $picture Profile picture URL
     * @param string|null $lisPersonSourcedid Student ID / external ID from LIS
     * @param string|null $lti11LegacyUserId Legacy LTI 1.1 user ID for backwards compatibility
     * @param array|null $message Resource link specific message data (only in rlid queries)
     */
    public function __construct(
        public readonly string $userId,
        public readonly array $roles,
        public readonly string $status = LtiNamesRolesProvisioningService::STATUS_ACTIVE,
        public readonly ?string $name = null,
        public readonly ?string $givenName = null,
        public readonly ?string $familyName = null,
        public readonly ?string $middleName = null,
        public readonly ?string $email = null,
        public readonly ?string $picture = null,
        public readonly ?string $lisPersonSourcedid = null,
        public readonly ?string $lti11LegacyUserId = null,
        public readonly ?array $message = null,
    ) {}

    /**
     * Create an LtiMember from the raw NRPS response array
     * 
     * @param array $data Raw member data from NRPS response
     * @return self
     */
    public static function fromArray(array $data): self
    {
        return new self(
            userId: $data['user_id'] ?? '',
            roles: $data['roles'] ?? [],
            status: $data['status'] ?? LtiNamesRolesProvisioningService::STATUS_ACTIVE,
            name: $data['name'] ?? null,
            givenName: $data['given_name'] ?? null,
            familyName: $data['family_name'] ?? null,
            middleName: $data['middle_name'] ?? null,
            email: $data['email'] ?? null,
            picture: $data['picture'] ?? null,
            lisPersonSourcedid: $data['lis_person_sourcedid'] ?? null,
            lti11LegacyUserId: $data['lti11_legacy_user_id'] ?? null,
            message: $data['message'] ?? null,
        );
    }

    /**
     * Create multiple LtiMember objects from an array of member data
     * 
     * @param array $membersData Array of raw member data arrays
     * @return LtiMember[]
     */
    public static function fromArrayList(array $membersData): array
    {
        return array_map(fn (array $data) => self::fromArray($data), $membersData);
    }

    /**
     * Convert to array
     * 
     * @return array
     */
    public function toArray(): array
    {
        return array_filter([
            'user_id' => $this->userId,
            'roles' => $this->roles,
            'status' => $this->status,
            'name' => $this->name,
            'given_name' => $this->givenName,
            'family_name' => $this->familyName,
            'middle_name' => $this->middleName,
            'email' => $this->email,
            'picture' => $this->picture,
            'lis_person_sourcedid' => $this->lisPersonSourcedid,
            'lti11_legacy_user_id' => $this->lti11LegacyUserId,
            'message' => $this->message,
        ], fn ($value) => $value !== null);
    }

    /**
     * Check if this member is active
     * 
     * @return bool
     */
    public function isActive(): bool
    {
        return $this->status === LtiNamesRolesProvisioningService::STATUS_ACTIVE;
    }

    /**
     * Check if this member has been deleted
     * 
     * @return bool
     */
    public function isDeleted(): bool
    {
        return $this->status === LtiNamesRolesProvisioningService::STATUS_DELETED;
    }

    /**
     * Check if this member has a specific role
     * 
     * @param string $role Role short name or full URI
     * @return bool
     */
    public function hasRole(string $role): bool
    {
        foreach ($this->roles as $memberRole) {
            if ($memberRole === $role || str_ends_with($memberRole, '#' . $role)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check if this member is an instructor or admin
     * 
     * @return bool
     */
    public function isInstructor(): bool
    {
        return $this->hasRole('Instructor') 
            || $this->hasRole('TeachingAssistant')
            || $this->hasRole('Administrator');
    }

    /**
     * Check if this member is a learner/student
     * 
     * @return bool
     */
    public function isLearner(): bool
    {
        return $this->hasRole('Learner');
    }

    /**
     * Get the display name (prioritizes full name, falls back to first + last)
     * 
     * @return string|null
     */
    public function getDisplayName(): ?string
    {
        if (!empty($this->name)) {
            return $this->name;
        }

        $parts = array_filter([$this->givenName, $this->familyName]);
        return !empty($parts) ? implode(' ', $parts) : null;
    }

    /**
     * Get the student ID (lis_person_sourcedid)
     * 
     * This is often used as the external identifier/student ID.
     * 
     * @return string|null
     */
    public function getStudentId(): ?string
    {
        return $this->lisPersonSourcedid;
    }

    /**
     * Check if email is available
     * 
     * @return bool
     */
    public function hasEmail(): bool
    {
        return !empty($this->email);
    }

    /**
     * Check if we have enough PII to create/match a user
     * 
     * @return bool
     */
    public function hasSufficientIdentifiers(): bool
    {
        return $this->hasEmail() || !empty($this->lisPersonSourcedid);
    }
}
