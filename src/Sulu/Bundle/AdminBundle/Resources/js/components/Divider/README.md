The `Divider` serves as a visual indicator to distinguish different sections of a page. Text inbetween the 
`Divider`-tags is shown at the center of the `Divider`. The `Divider` can also be used without any text. This will
result in a horizontal line.

```
<Divider>I am the mighty Divider</Divider>
```
Empty `Divider` example:

```
<Divider />
```

A `description` is shown centered below the `Divider`.

```
<Divider description="Additional information about the following section">I am the mighty Divider</Divider>
```

Passing `onCollapse` and `onExpand` turns the whole row into a toggle with a chevron, aligned left together with the
`description`. The `expanded` prop controls the state, and a collapsed `Divider` hides its `description`.

```
const [expanded, setExpanded] = React.useState(true);

<Divider
    description="Additional information about the following section"
    expanded={expanded}
    onCollapse={() => setExpanded(false)}
    onExpand={() => setExpanded(true)}
>
    I am the mighty collapsible Divider
</Divider>
```
