// @flow
import getWorkflowDots from '../../../utils/getWorkflowDots';
import type {WorkflowDots} from '../../../utils/getWorkflowDots';

/**
 * Returns `null` for a fully published row, which needs no indicator.
 */
export default function getPublishIndicatorProps(item: Object): ?WorkflowDots {
    const {published, publishedState, workflowPlace} = item;

    if (publishedState === undefined && published === undefined && workflowPlace === undefined) {
        return null;
    }

    const draft = !publishedState;
    const isPublished = !!published;

    const needsIndicator = workflowPlace !== undefined
        ? workflowPlace !== 'published'
        : (draft || !isPublished);

    return needsIndicator ? getWorkflowDots(workflowPlace, draft, isPublished) : null;
}
