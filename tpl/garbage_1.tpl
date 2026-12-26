<div class="trashcols">
	{{#each items as | item |}}
		<div class="{{item.rowClass}} trashcol">
			<span class="trashtype" style="color:{{item.accent}}">{{item.trashType}}</span>
			<img class="trashcan" src="{{item.binUri}}" />
			<span class="trashdate">{{item.trashDate}}</span>
		</div>
	{{/each}}
</div>