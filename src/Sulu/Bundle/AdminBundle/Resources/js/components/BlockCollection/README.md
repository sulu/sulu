This component allows to have multiple [`Block`](#block) components in a collection. These blocks can also be reordered
in different ways.

The `value` this component is passed has to be an array. For each entry in this array a `Block` is rendered. The
rendering of these `Blocks` can be affected by the passed `renderBlockContent` callback. This callback retrieves the
`value` for this specific block as argument, and should return the rendered JSX.

```javascript
const [value, setValue] = React.useState([{content: 'That is some content'}, {content: 'That is some more content'}]);

const renderBlockContent = (value) => (<p>{value.content || <i>There is no content</i>}</p>);

<BlockCollection onChange={setValue} value={value} renderBlockContent={renderBlockContent} />
```

By passing the `types` argument to the block it is possible to allow every single `Block` to be chosen a specific type.
This can also have an impact on the rendering of the block. This is enabled by having a `type` passed as second
argument to the `renderBlockContent` callback if types are available.

```javascript
const [value, setValue] = React.useState([]);

const types = {
    type1: 'Type 1',
    type2: 'Type 2',
};

const renderBlockContent = (value, type) => 'This block does not really care about its value... But about its type, which is ' + type;

<BlockCollection
    onChange={setValue}
    renderBlockContent={renderBlockContent}
    types={types}
    value={value}
/>
```

It is also possible to set the minimum and maximum amount of blocks on the `BlockCollection`, so it does not allow to
have more or less blocks.

```javascript
const [value, setValue] = React.useState([]);

const renderBlockContent = (value) => 'A not so unique block';

<BlockCollection
    maxOccurs={5}
    minOccurs={2}
    onChange={setValue}
    renderBlockContent={renderBlockContent}
    value={value}
/>
```

The `generateBlockIds` prop is an optional callback receiving the amount of needed ids and returning a promise with
that many new ids. If it is passed, duplicated, copied and cut blocks lose their `_id`, and the duplicated blocks
receive new ones, so the ids stay unique.

```javascript
const [value, setValue] = React.useState([{_id: 'a1', content: 'First'}, {_id: 'a2', content: 'Second'}]);
let counter = 0;

const generateBlockIds = (count) => Promise.resolve(Array.from({length: count}, () => 'generated-' + ++counter));
const renderBlockContent = (value) => <p>{value.content} ({value._id})</p>;

<BlockCollection
    generateBlockIds={generateBlockIds}
    onChange={setValue}
    renderBlockContent={renderBlockContent}
    value={value}
/>
```

The `movable` flag can be used to disable the moving feature of blocks.

```javascript
const [value, setValue] = React.useState([{content: 'That is some content'}, {content: 'That is some more content'}]);

const renderBlockContent = (value) => (<p>{value.content || <i>There is no content</i>}</p>);

<BlockCollection movable={false} onChange={setValue} value={value} renderBlockContent={renderBlockContent} />
```

Setting the `collapsable` flag to false will cause all blocks to be expanded and there will be no possibility to
collapse them.

```javascript
const [value, setValue] = React.useState([{content: 'That is some content'}, {content: 'That is some more content'}]);

const renderBlockContent = (value) => (<p>{value.content || <i>There is no content</i>}</p>);

<BlockCollection collapsable={false} onChange={setValue} value={value} renderBlockContent={renderBlockContent} />
```

The labels of the control collapsing and expanding all blocks at once can be replaced with
`collapseAllText` and `expandAllText`.

```javascript
const [value, setValue] = React.useState([{content: 'That is some content'}, {content: 'That is some more content'}]);

const renderBlockContent = (value) => (<p>{value.content || <i>There is no content</i>}</p>);

<BlockCollection
    collapseAllText="Collapse all sections"
    expandAllText="Expand all sections"
    onChange={setValue}
    renderBlockContent={renderBlockContent}
    value={value}
/>
```
