// @flow
export type WorkflowDots = {|
    draft: boolean,
    published: boolean,
|};

/**
 * Content that carries no workflow place falls back to the plain draft and published flags.
 * Without a review dot, `review` shows the dots of `unpublished` and `review_draft` those of `draft`.
 */
export default function getWorkflowDots(workflowPlace: ?string, draft: boolean, published: boolean): WorkflowDots {
    switch (workflowPlace) {
        case 'published':
            return {draft: false, published: true};
        case 'unpublished':
        case 'review':
            return {draft: true, published: false};
        case 'draft':
        case 'review_draft':
            return {draft: true, published: true};
        default:
            return {draft, published};
    }
}
