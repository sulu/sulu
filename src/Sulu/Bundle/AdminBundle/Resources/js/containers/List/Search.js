// @flow
import React from 'react';
import {observer} from 'mobx-react';
import {action, observable} from 'mobx';
import Input from '../../components/Input/Input';
import {translate} from '../../utils/Translator';

type Props = {
    onSearch: (search: ?string) => void,
    placeholder?: string,
    value: ?string,
};

@observer
class Search extends React.Component<Props> {
    @observable collapsed: boolean = true;
    @observable value: ?string;

    @action setCollapsed(collapsed: boolean) {
        this.collapsed = collapsed;
    }

    @action setValue(value: ?string) {
        this.value = value;
    }

    updateValue(value: ?string) {
        this.setValue(value);

        if (value) {
            this.setCollapsed(false);
        }
    }

    componentDidMount() {
        this.updateValue(this.props.value);
    }

    componentDidUpdate(prevProps: Props) {
        if (prevProps.value !== this.props.value) {
            this.updateValue(this.props.value);
        }
    }

    handleChange = (value: ?string) => {
        this.setValue(value);
    };

    handleKeyPress = (key: ?string) => {
        if (key === 'Enter') {
            this.search();
        }
    };

    search = () => {
        if (!this.collapsed && !this.value) {
            this.setCollapsed(true);
        }

        this.props.onSearch(this.value);
    };

    handleBlur = () => {
        this.search();
    };

    handleIconClick = () => {
        if (this.collapsed) {
            this.setCollapsed(false);
        }
    };

    handleClearClick = () => {
        this.setValue(undefined);
        this.search();
    };

    render() {
        const placeholder = this.props.placeholder || translate('sulu_admin.list_search_placeholder');

        return (
            <label aria-label={placeholder}>
                <Input
                    collapsed={this.collapsed}
                    icon="su-search"
                    onBlur={this.handleBlur}
                    onChange={this.handleChange}
                    onClearClick={this.handleClearClick}
                    onIconClick={this.handleIconClick}
                    onKeyPress={this.handleKeyPress}
                    placeholder={placeholder}
                    skin="dark"
                    value={this.value}
                />
            </label>
        );
    }
}

export default Search;
