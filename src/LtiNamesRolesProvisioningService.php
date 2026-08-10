<?php

namespace Packback\Lti1p3;

use Packback\Lti1p3\Helpers\Helpers;

/**
 * LTI Names and Role Provisioning Service (NRPS) v2.0
 *
 * Provides access to course roster/membership data from the LMS.
 *
 * @see https://www.imsglobal.org/spec/lti-nrps/v2p0
 */
class LtiNamesRolesProvisioningService extends LtiAbstractService
{
    public const CONTENTTYPE_MEMBERSHIPCONTAINER = 'application/vnd.ims.lti-nrps.v2.membershipcontainer+json';

    /**
     * Role URI constants for filtering
     */
    public const ROLE_LEARNER = 'http://purl.imsglobal.org/vocab/lis/v2/membership#Learner';
    public const ROLE_INSTRUCTOR = 'http://purl.imsglobal.org/vocab/lis/v2/membership#Instructor';
    public const ROLE_TEACHING_ASSISTANT = 'http://purl.imsglobal.org/vocab/lis/v2/membership#TeachingAssistant';
    public const ROLE_MENTOR = 'http://purl.imsglobal.org/vocab/lis/v2/membership#Mentor';
    public const ROLE_ADMINISTRATOR = 'http://purl.imsglobal.org/vocab/lis/v2/institution/person#Administrator';

    /**
     * Member status constants
     */
    public const STATUS_ACTIVE = 'Active';
    public const STATUS_INACTIVE = 'Inactive';
    public const STATUS_DELETED = 'Deleted';

    /**
     * Last response headers (for accessing Link headers)
     */
    private ?array $lastResponseHeaders = null;

    /**
     * Check if a member has a specific role
     *
     * @param  array  $member  Member data from NRPS response
     * @param  string  $role  Role to check (short name or full URI)
     * @return bool True if member has the role
     */
    public static function memberHasRole(array $member, string $role): bool
    {
        $roles = $member['roles'] ?? [];

        foreach ($roles as $memberRole) {
            // Check for exact match or short name match
            if ($memberRole === $role || str_ends_with($memberRole, '#'.$role)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if a member is an instructor (or equivalent admin role)
     *
     * @param  array  $member  Member data from NRPS response
     * @return bool True if member is an instructor/admin
     */
    public static function isInstructor(array $member): bool
    {
        return self::memberHasRole($member, 'Instructor')
            || self::memberHasRole($member, 'TeachingAssistant')
            || self::memberHasRole($member, 'Administrator');
    }

    /**
     * Check if a member is a learner/student
     *
     * @param  array  $member  Member data from NRPS response
     * @return bool True if member is a learner
     */
    public static function isLearner(array $member): bool
    {
        return self::memberHasRole($member, 'Learner');
    }

    /**
     * Check if a member is active (not inactive or deleted)
     *
     * @param  array  $member  Member data from NRPS response
     * @return bool True if member status is Active or not specified (defaults to Active)
     */
    public static function isActive(array $member): bool
    {
        $status = $member['status'] ?? self::STATUS_ACTIVE;

        return $status === self::STATUS_ACTIVE;
    }

    public function getScope(): array
    {
        return [LtiConstants::NRPS_SCOPE_MEMBERSHIP_READONLY];
    }

    /**
     * Get the context memberships URL from the service data
     */
    public function getContextMembershipsUrl(): string
    {
        return $this->getServiceData()['context_memberships_url'] ?? '';
    }

    /**
     * Get all members from the context (course roster)
     *
     * @param  array  $options  Query parameters:
     *                          - 'role' => string: Filter by role URI or short name (e.g., 'Learner', 'Instructor')
     *                          - 'limit' => int: Maximum number of members per page (platform may return more or less)
     *                          - 'rlid' => string: Resource Link ID to filter by specific resource link
     * @return array Array of member objects
     */
    public function getMembers(array $options = []): array
    {
        $url = Helpers::buildUrlWithQueryParams($this->getContextMembershipsUrl(), $options);

        $request = new ServiceRequest(
            ServiceRequest::METHOD_GET,
            $url,
            ServiceRequest::TYPE_GET_MEMBERSHIPS
        );
        $request->setAccept(static::CONTENTTYPE_MEMBERSHIPCONTAINER);

        return $this->getAll($request, 'members');
    }

    /**
     * Get members filtered by role
     *
     * @param  string  $role  Role URI or short name (e.g., 'Learner', 'Instructor', or full URI)
     * @param  array  $options  Additional options (limit, rlid)
     * @return array Array of member objects matching the role
     */
    public function getMembersByRole(string $role, array $options = []): array
    {
        $options['role'] = $role;

        return $this->getMembers($options);
    }

    /**
     * Get only learner/student members
     *
     * @param  array  $options  Additional options (limit, rlid)
     * @return array Array of learner member objects
     */
    public function getLearners(array $options = []): array
    {
        return $this->getMembersByRole('Learner', $options);
    }

    /**
     * Get only instructor members
     *
     * @param  array  $options  Additional options (limit, rlid)
     * @return array Array of instructor member objects
     */
    public function getInstructors(array $options = []): array
    {
        return $this->getMembersByRole('Instructor', $options);
    }

    /**
     * Get members for a specific Resource Link
     *
     * This filters the roster to only those who can access the specific resource link.
     * The response may include additional message data with resource-specific parameters.
     *
     * @param  string  $resourceLinkId  The resource link ID from the launch
     * @param  array  $options  Additional options (role, limit)
     * @return array Array of member objects for the resource link
     */
    public function getResourceLinkMembers(string $resourceLinkId, array $options = []): array
    {
        $options['rlid'] = $resourceLinkId;

        return $this->getMembers($options);
    }

    /**
     * Get a single page of members with full response including context info
     *
     * Unlike getMembers() which returns just the members array, this returns
     * the full response including context information and allows manual pagination.
     *
     * @param  array  $options  Query parameters
     * @return array Full response with 'id', 'context', 'members' keys
     */
    public function getMembersPage(array $options = []): array
    {
        $url = Helpers::buildUrlWithQueryParams($this->getContextMembershipsUrl(), $options);

        $request = new ServiceRequest(
            ServiceRequest::METHOD_GET,
            $url,
            ServiceRequest::TYPE_GET_MEMBERSHIPS
        );
        $request->setAccept(static::CONTENTTYPE_MEMBERSHIPCONTAINER);

        $response = $this->makeServiceRequest($request);

        // Store headers for pagination access
        $this->lastResponseHeaders = $response['headers'] ?? null;

        return $response['body'] ?? [];
    }

    /**
     * Get the URL for the next page of members from the last response
     *
     * Returns null if there are no more pages.
     *
     * @return string|null Next page URL or null if no more pages
     */
    public function getNextPageUrl(): ?string
    {
        return $this->extractLinkUrl('next');
    }

    /**
     * Get the differences URL from the last response
     *
     * The differences URL can be used to get incremental changes since the
     * last sync. Members may have status 'Deleted' if they were removed.
     *
     * @return string|null Differences URL or null if not provided
     */
    public function getDifferencesUrl(): ?string
    {
        return $this->extractLinkUrl('differences');
    }

    /**
     * Check if there are more pages of members available
     *
     * @return bool True if next page URL exists
     */
    public function hasMorePages(): bool
    {
        return $this->getNextPageUrl() !== null;
    }

    /**
     * Get member differences since a previous sync
     *
     * This uses the differences URL from a previous response to get only
     * members that have been added, changed, or deleted since then.
     *
     * @param  string  $differencesUrl  The differences URL from a previous response
     * @return array Array of member objects with changes (may include status='Deleted')
     */
    public function getMemberDifferences(string $differencesUrl): array
    {
        $request = new ServiceRequest(
            ServiceRequest::METHOD_GET,
            $differencesUrl,
            ServiceRequest::TYPE_GET_MEMBERSHIPS
        );
        $request->setAccept(static::CONTENTTYPE_MEMBERSHIPCONTAINER);

        return $this->getAll($request, 'members');
    }

    /**
     * Extract a Link header URL by relation type
     *
     * @param  string  $rel  The relation type (e.g., 'next', 'differences')
     * @return string|null The URL or null if not found
     */
    private function extractLinkUrl(string $rel): ?string
    {
        if (empty($this->lastResponseHeaders)) {
            return null;
        }

        $linkHeader = $this->lastResponseHeaders['Link'] ?? $this->lastResponseHeaders['link'] ?? '';

        // Parse Link header: <url>; rel="next", <url2>; rel="differences"
        $pattern = '/<([^>]+)>;\s*rel=["\']?'.preg_quote($rel, '/').'["\']?/i';

        if (preg_match($pattern, $linkHeader, $matches)) {
            return $matches[1];
        }

        return null;
    }
}
