// @flow

export type WorkflowTransitionRequestStatus =
    | 'pending'
    | 'approved'
    | 'cancelled'
    | 'published'
    | 'bypassed'
    | 'unknown';

/** A validator's decision starts pending and is answered later, possibly by a worker. */
export type CheckStatus = 'pending' | 'approved' | 'rejected';

/** A person's decision exists only once they decided, so it has no pending case. */
export type ApprovalStatus = 'approved' | 'rejected';

/** Either a translation key with its parameters, or text no fixed key could express. */
export type DecisionMessage = {|
    key: ?string,
    parameters: {[string]: string | number},
    text: ?string,
|};

export type User = {|
    fullName: string,
    id: number | string,
|};

export type WorkflowTransitionRequestCheck = {|
    decidedAt: ?string,
    id: string,
    messages: Array<DecisionMessage>,
    required: boolean,
    status: CheckStatus,
    validatorKey: string,
|};

export type WorkflowTransitionRequestApproval = {|
    decidedAt: ?string,
    id: string,
    messages: Array<DecisionMessage>,
    reviewer: ?User,
    status: ApprovalStatus,
|};

export type ApprovalProgress = {|
    approved: number,
    rejected: number,
    required: number,
|};

/**
 * What the current user may do with this request. Articles and snippets carry no `_permissions`, so
 * the answer travels with the request.
 */
export type WorkflowTransitionRequestPermissions = {|
    cancel: boolean,
    publish: boolean,
    retry: boolean,
    review: boolean,
|};

export type WorkflowTransitionRequestAction = {|
    key: string,
    label: string,
    /** Values for the placeholders of the translated label, for example a date. */
    labelParameters?: {[string]: string},
|};

export type WorkflowTransitionRequestData = {|
    /** Added by bundles: the footer of the review overlay shows them next to the actions of the core. */
    actions?: Array<WorkflowTransitionRequestAction>,
    approvalProgress: ApprovalProgress,
    approvals: Array<WorkflowTransitionRequestApproval>,
    checks: Array<WorkflowTransitionRequestCheck>,
    createdBy: ?User,
    data?: {[string]: mixed},
    id: string,
    locale: string,
    permissions: WorkflowTransitionRequestPermissions,
    /** `created` waits for the data of the requester and cannot be reviewed, `open` can. */
    place?: 'created' | 'open',
    requestedAt: string,
    resourceId: string,
    resourceKey: string,
    status: WorkflowTransitionRequestStatus,
    /** Added by bundles: replaces the message of the banner, e.g. to tell that the publish is scheduled. */
    statusMessage?: {message: string, parameters?: {[string]: string}},
|};

export type PreValidationResult = {|
    key: string,
    messages: Array<DecisionMessage>,
    passed: boolean,
|};
