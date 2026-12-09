// @flow
import jexl from 'jexl';
import {translate} from '../../../utils/Translator';
import AbstractFormToolbarAction from './AbstractFormToolbarAction';

export default class PublishToolbarAction extends AbstractFormToolbarAction {
    getToolbarItemConfig() {
        const {
            label = 'sulu_admin.publish',
            visible_condition: visibleCondition,
        } = this.options;

        if (typeof label !== 'string') {
            throw new Error('The "label" option must be a string!');
        }

        const {dirty, data} = this.resourceFormStore;

        const visibleConditionFulfilled = !visibleCondition || jexl.evalSync(visibleCondition, this.conditionData);

        if (visibleConditionFulfilled && !dirty) {
            return {
                label: translate(label),
                disabled: data.publishedState === undefined || !!data.publishedState,
                onClick: () => {
                    this.form.submit({action: 'publish'});
                },
                type: 'button',
            };
        }
    }
}
